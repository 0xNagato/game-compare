<?php

namespace App\Actions\Compare;

use App\Actions\Compare\Concerns\HandlesCompareMatches;
use App\DataTransferObjects\ComparePageData;
use App\DataTransferObjects\Media\ImageMediaItem;
use App\DataTransferObjects\PresentedProductData;
use App\Models\CrossReferenceEntry;
use App\Models\PriceSeriesAggregate;
use App\Models\Product;
use App\Models\SkuRegion;
use App\Services\Catalogue\PriceCrossReferencer;
use App\Services\Compare\SpotlightProductScorer;
use App\Support\Media\ProductMediaResolver;
use App\Support\ProductPresenter;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class BuildComparePageDataAction
{
    use HandlesCompareMatches;

    /**
     * Request-local memoization for Schema::hasTable().
     *
     * On Postgres this can be surprisingly expensive (pg_catalog probes), and we
     * call it multiple times while building the compare page.
     *
     * @var array<string, bool>
     */
    private array $tableExistsCache = [];

    /**
     * Compare page cache repository (memoized per request).
     */
    private ?\Illuminate\Contracts\Cache\Repository $compareCache = null;

    public function __construct(private readonly SpotlightProductScorer $spotlightScorer) {}

    protected function hasTable(string $table): bool
    {
        return $this->tableExistsCache[$table] ??= Schema::hasTable($table);
    }

    /**
     * The compare page originally used persisted rows from `cross_reference_entries`.
     *
     * We now also support a runtime build via {@see PriceCrossReferencer}, which is useful:
     * - during early bootstrapping (table not present yet)
     * - when you want the compare explorer to reflect the live merged catalog sources
     */
    protected function shouldUseRuntimeCrossReferences(): bool
    {
        if ((bool) config('catalogue.cross_reference.use_runtime_referencer', false)) {
            return true;
        }

        // If the table doesn't exist, runtime is the only viable option.
        return ! $this->hasTable('cross_reference_entries');
    }

    /**
     * The app currently defaults to the database cache store; on Postgres (often
     * over a network connection) DB-backed cache reads can take seconds.
     *
     * For the compare page, prefer local file cache in local/testing.
     */
    protected function compareCache(): \Illuminate\Contracts\Cache\Repository
    {
        if ($this->compareCache) {
            return $this->compareCache;
        }

        $overrideStore = config('compare.cache_store');

        if (is_string($overrideStore) && $overrideStore !== '') {
            return $this->compareCache = Cache::store($overrideStore);
        }

        $defaultStore = (string) config('cache.default');

        if (app()->environment(['local', 'testing']) && $defaultStore === 'database') {
            return $this->compareCache = Cache::store('file');
        }

        return $this->compareCache = Cache::store($defaultStore);
    }

    public function handle(bool $withCrossReference = true): ComparePageData
    {
        $spotlight = $this->loadSpotlightProducts();
        $initialProduct = $this->resolveInitialProduct($spotlight);

        if (! $initialProduct) {
            $initialProduct = $this->placeholderProduct();
        }

        if (empty($spotlight)) {
            $spotlight = [$initialProduct];
        }

        $regionOptions = $this->loadRegionOptions();
        if (empty($regionOptions)) {
            $regionOptions = ['US', 'EU', 'JP'];
        }

        $stats = $withCrossReference
            ? $this->loadCrossReferenceStats()
            : $this->emptyCrossReferenceStats();

        // For safety: default to a bounded initial payload. Loading all matches is expensive.
        $frontendLimit = $this->normalizeFrontendLimit(config('catalogue.cross_reference.frontend_limit', 500));

        $matches = [];

        if ($withCrossReference) {
            $matches = $this->loadPrioritizedMatches($frontendLimit);
        }

        if ($withCrossReference) {
            $stats['displayed'] = count($matches);
            $stats['display_limit'] = $frontendLimit;
        } else {
            $stats['displayed'] = 0;
            $stats['display_limit'] = $frontendLimit;
        }

        $apiEndpoints = [
            'stats' => route('api.compare.stats'),
            'entries' => route('api.compare.entries'),
            'spotlight' => route('api.compare.spotlight'),
        ];

        $platformFilters = $this->extractPlatformFilters($matches);
        $currencyFilters = $this->extractCurrencyFilters($matches);

        return new ComparePageData(
            initialProduct: $initialProduct,
            spotlight: $spotlight,
            regionOptions: $regionOptions,
            crossReferenceStats: $stats,
            apiEndpoints: $apiEndpoints,
            crossReferenceMatches: $matches,
            crossReferencePlatforms: $platformFilters,
            crossReferenceCurrencies: $currencyFilters,
        );
    }

    /**
     * @return array<string, int|string|array>
     */
    protected function emptyCrossReferenceStats(): array
    {
        return [
            'total' => 0,
            'digital' => 0,
            'physical' => 0,
            'both' => 0,
            'platforms' => [],
            'currencies' => [],
            'generated_at' => null,
            'displayed' => 0,
            'display_limit' => null,
        ];
    }

    protected function placeholderProduct(): PresentedProductData
    {
        return PresentedProductData::fromArray([
            'id' => 0,
            'name' => 'Spotlight warming up',
            'slug' => 'spotlight-warming-up',
            'platform' => 'TBD',
            'category' => null,
            'release_date' => null,
            'rating' => null,
            'popularity_score' => null,
            'image' => asset('images/placeholders/game-cover.svg'),
            'trailer_url' => null,
            'trailer_thumbnail' => asset('images/placeholders/game-cover.svg'),
            'trailer_play_url' => null,
            'trailer_source' => null,
            'trailer_title' => null,
            'region_codes' => [],
            'price_summary' => null,
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @return PresentedProductData[]
     */
    protected function loadSpotlightProducts(): array
    {
        if (! $this->hasTable('products')) {
            // No local products yet — try external Top 20 bootstrap
            return $this->bootstrapTopSpotlight();
        }
        /**
         * @var Collection<int, array<string, mixed>> $payload
         */
        $cacheKey = 'compare:spotlight-products:v8';
        $cacheTtl = now()->addMinutes(15);

        $builder = function (): Collection {
            $hasLegacyMedia = $this->hasTable('product_media');
            $hasMediaTable = $this->hasTable('media');
            $hasToplists = $this->hasTable('provider_toplists') && $this->hasTable('provider_toplist_items');

            $toplistRanks = $hasToplists
                ? $this->loadSpotlightToplistRankMaps(limitPerProvider: 80)
                : ['rawg' => [], 'igdb' => [], 'psstore' => []];
            $toplistCandidateIds = array_values(array_unique(array_merge(
                array_keys($toplistRanks['rawg'] ?? []),
                array_keys($toplistRanks['igdb'] ?? []),
                array_keys($toplistRanks['psstore'] ?? [])
            )));

            // We often have multiple `products` rows representing region/platform variants of the
            // same underlying game. Oversample and dedupe before scoring/limiting so landing +
            // compare both render one spotlight card per canonical game.
            $candidateLimit = 80;

            $query = Product::query()
                ->select([
                    'id',
                    'name',
                    'slug',
                    'platform',
                    'category',
                    'release_date',
                    'updated_at',
                    'popularity_score',
                    'rating',
                    'external_ids',
                    'metadata',
                ])
                // Spotlight is driven by Rust-persisted provider toplists (RAWG/IGDB).
                // If toplists are missing/empty (bootstrap/testing), fall back to external_ids.
                ->when(
                    count($toplistCandidateIds) >= 20,
                    fn ($q) => $q->whereIn('id', $toplistCandidateIds),
                    fn ($q) => $q->where(function ($q): void {
                        $q->whereNotNull('external_ids->igdb')
                            ->orWhereNotNull('external_ids->rawg');
                    })
                )
                ->with([
                    'skuRegions' => fn ($query) => $query
                        ->select(['id', 'product_id', 'region_code', 'retailer', 'currency', 'is_active']),
                    'platforms:id,name,code,family',
                ]);

            // Spotlight image/video fallback relies on Spatie media attached to video games.
            // Eager-load it when available to avoid N+1 queries through the resolver.
            if ($hasMediaTable) {
                $query->with([
                    'media',
                    'videoGames' => fn ($relation) => $relation
                        ->select(['id', 'product_id', 'title', 'created_at', 'updated_at'])
                        ->orderByDesc('updated_at'),
                    'videoGames.media',
                ]);
            }

            if ($hasLegacyMedia) {
                $query->with([
                    'productMedia' => fn ($relation) => $relation
                        ->orderByRaw("CASE WHEN media_type = 'video' THEN 0 ELSE 1 END")
                        ->orderByDesc('is_primary')
                        ->orderByDesc('quality_score')
                        ->orderByDesc('fetched_at')
                        ->orderByDesc('id')
                        ->limit(18),
                ]);
            } else {
                // If legacy product_media is not present, we still want some video game context.
                // Note: video_games does not guarantee vendor sync columns; stick to safe columns.
                $query->with([
                    'videoGames' => fn ($relation) => $relation
                        ->select(['id', 'product_id', 'title', 'created_at', 'updated_at'])
                        ->orderByDesc('updated_at')
                        ->limit(50), // Prevent loading 10k+ video games per product
                ]);

                if ($hasMediaTable) {
                    $query->with('videoGames.media');
                }
            }

            // First, try to get products with video content
            $productsWithVideos = collect();

            if ($hasMediaTable) {
                $productsWithVideos = (clone $query)
                    ->whereHas('videoGames', function ($videoQuery) {
                        $videoQuery->whereHas('media', function ($mediaQuery) {
                            $mediaQuery->whereIn('collection_name', [
                                'game_videos',
                                'giantbomb-videos',
                                'provider-videos',
                                'igdb-videos',
                            ]);
                        });
                    })
                    // Rank by IGDB-driven popularity with safe fallbacks
                    ->orderByDesc('popularity_score')
                    ->orderByDesc('rating')
                    ->orderByDesc('release_date')
                    ->orderByDesc('updated_at')
                    ->limit($candidateLimit)
                    ->get();
            }

            // If we don't have enough games with videos, fill with regular games
            $products = $productsWithVideos;
            if ($productsWithVideos->count() < 20) {
                $existingIds = $productsWithVideos->pluck('id')->toArray();
                $additionalProducts = $query
                    ->whereNotIn('id', $existingIds)
                    ->orderByDesc('popularity_score')
                    ->orderByDesc('rating')
                    ->orderByDesc('release_date')
                    ->orderByDesc('updated_at')
                    ->limit(max(0, $candidateLimit - $productsWithVideos->count()))
                    ->get();

                $products = $productsWithVideos->merge($additionalProducts);
            }

            // Warm media in one batch to avoid N+1 cache-store roundtrips when
            // presenting spotlight cards (and their gallery) on landing/compare.
            // This is especially important when the default cache driver is `database`.
            ProductMediaResolver::resolveMany($products, true);

            $aggregates = ProductPresenter::aggregateMap($products);

            $spatieCoverImages = $this->spotlightCoverImagesFromSpatie($products);

            $collection = $products
                ->map(function (Product $product) use ($aggregates, $spatieCoverImages, $toplistRanks, $hasToplists): array {
                    $aggregateSet = $aggregates->get($product->id);

                    $presented = ProductPresenter::present($product, $aggregateSet);

                    // Used for upstream dedupe; removed before returning.
                    $presented['canonical_key'] = $this->spotlightCanonicalKey($product);

                    // Spotlight cover fallback order:
                    // 1) legacy product_media (handled by presenter)
                    // 2) Spatie videoGames->media (preferred)
                    // 3) cross-reference best match (applied in a second pass below)
                    if (empty($presented['image'])) {
                        $presented['image'] = $spatieCoverImages[$product->id] ?? null;
                    }

                    // Prefer toplist ranks when the schema is present; fall back to legacy
                    // metadata ranks for older DB snapshots or early bootstraps.
                    if ($hasToplists && (! empty($toplistRanks['rawg']) || ! empty($toplistRanks['igdb']) || ! empty($toplistRanks['psstore']))) {
                        $rawgRank = $toplistRanks['rawg'][$product->id] ?? null;
                        $igdbRank = $toplistRanks['igdb'][$product->id] ?? null;
                        $psstoreRank = $toplistRanks['psstore'][$product->id] ?? null;
                        $best = null;
                        foreach ([$rawgRank, $igdbRank, $psstoreRank] as $rank) {
                            if (! is_int($rank) || $rank <= 0) {
                                continue;
                            }
                            $best = $best === null ? $rank : min($best, $rank);
                        }

                        $presented['_spotlight_rank_rawg'] = $rawgRank;
                        $presented['_spotlight_rank_igdb'] = $igdbRank;
                        $presented['_spotlight_rank_psstore'] = $psstoreRank;
                        $presented['_spotlight_best_rank'] = $best;
                    } else {
                        $providerRanks = $this->spotlightProviderRanks($product);
                        $presented['_spotlight_rank_rawg'] = $providerRanks['rawg'];
                        $presented['_spotlight_rank_igdb'] = $providerRanks['igdb'];
                        $presented['_spotlight_rank_psstore'] = null;
                        $presented['_spotlight_best_rank'] = $providerRanks['best_rank'];
                    }

                    $score = $this->spotlightScorer->score($product, $aggregateSet);

                    $presented['spotlight_score'] = $score->toArray();
                    $presented['spotlight_gallery'] = $this->transformGallery($product);
                    $presented['platform_labels'] = $this->resolvePlatformLabels($product, $score->context());
                    $presented['retailer_names'] = $score->context()['retailer_names'] ?? [];

                    return $presented;
                });

            $missingImageIds = $collection
                ->filter(static fn (array $item): bool => empty($item['image']))
                ->pluck('id')
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $crossReferenceImages = $this->spotlightCoverImagesFromCrossReferences($missingImageIds);

            $collection = $collection
                ->map(function (array $item) use ($crossReferenceImages): array {
                    if (empty($item['image'])) {
                        $id = isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null;

                        $item['image'] = $id !== null
                            ? ($crossReferenceImages[$id] ?? asset('images/placeholders/game-cover.svg'))
                            : asset('images/placeholders/game-cover.svg');
                    }

                    return $item;
                });

            // Dedupe variants (platform/region) into one canonical spotlight item before ranking.
            // This must happen before cache write so all consumers (compare + landing) are fixed.
            $collection = $this->dedupeSpotlightCollection($collection);

            $limit = 20;
            $perSource = 10;

            $sorted = $collection
                ->filter(static fn (array $item): bool => ! empty($item['image']) && ! empty($item['name']))
                ->sort(function (array $a, array $b): int {
                    // Prefer provider-ranked monthly entries; within that, prefer stronger compare readiness.
                    $rankA = is_numeric($a['_spotlight_best_rank'] ?? null) ? (int) $a['_spotlight_best_rank'] : PHP_INT_MAX;
                    $rankB = is_numeric($b['_spotlight_best_rank'] ?? null) ? (int) $b['_spotlight_best_rank'] : PHP_INT_MAX;
                    $hasRankA = (int) ($rankA !== PHP_INT_MAX);
                    $hasRankB = (int) ($rankB !== PHP_INT_MAX);
                    if ($hasRankA !== $hasRankB) {
                        return $hasRankB <=> $hasRankA;
                    }
                    if ($rankA !== $rankB) {
                        return $rankA <=> $rankB;
                    }

                    $scoreA = (float) data_get($a, 'spotlight_score.total', 0);
                    $scoreB = (float) data_get($b, 'spotlight_score.total', 0);
                    if ($scoreA !== $scoreB) {
                        return $scoreB <=> $scoreA;
                    }

                    // Trailer presence is a tie-breaker (not the primary sort signal).
                    $trailA = (int) (! empty($a['trailer_url']));
                    $trailB = (int) (! empty($b['trailer_url']));
                    if ($trailA !== $trailB) {
                        return $trailB <=> $trailA;
                    }

                    $popA = is_numeric($a['popularity_score'] ?? null) ? (float) $a['popularity_score'] : 0.0;
                    $popB = is_numeric($b['popularity_score'] ?? null) ? (float) $b['popularity_score'] : 0.0;
                    if ($popA !== $popB) {
                        return $popB <=> $popA;
                    }

                    return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
                })
                ->values();

            // Aim for a blend of RAWG + IGDB monthly picks when both are present.
            $rawg = $sorted
                ->filter(static fn (array $item): bool => is_numeric($item['_spotlight_rank_rawg'] ?? null))
                ->take($perSource)
                ->values();

            $igdb = $sorted
                ->filter(static fn (array $item): bool => is_numeric($item['_spotlight_rank_igdb'] ?? null))
                ->take($perSource)
                ->values();

            $mixed = collect();
            for ($i = 0; $i < $perSource; $i++) {
                if (isset($rawg[$i])) {
                    $mixed->push($rawg[$i]);
                }
                if (isset($igdb[$i])) {
                    $mixed->push($igdb[$i]);
                }
            }

            $result = $mixed
                ->merge($sorted)
                ->unique(static fn (array $item): string => (string) ($item['id'] ?? '0'))
                ->take($limit)
                ->values();

            $result = $result
                ->map(static function (array $item): array {
                    unset(
                        $item['_spotlight_rank_rawg'],
                        $item['_spotlight_rank_igdb'],
                        $item['_spotlight_rank_psstore'],
                        $item['_spotlight_best_rank']
                    );

                    return $item;
                });

            if ($result->isEmpty()) {
                // If DB produced nothing useful, fallback to external bootstrap (not cached in this key)
                return collect();
            }

            return $result;
        };

        // In tests, avoid cross-test cache pollution (the array cache store persists in-process).
        // Production still benefits from a warm spotlight payload.
        $payload = app()->runningUnitTests()
            ? $builder()
            : $this->compareCache()->remember($cacheKey, $cacheTtl, $builder);

        // If DB cache miss or empty, try external bootstrap and cache separately
        if ($payload->isEmpty()) {
            $bootstrap = $this->bootstrapTopSpotlight();
            if (! empty($bootstrap)) {
                return $bootstrap;
            }
        }

        return $payload
            ->map(static fn (array $item) => PresentedProductData::fromArray($item))
            ->all();
    }

    /**
     * Load the most recent ranked toplist items for Spotlight.
     *
     * @return array{rawg: array<int,int>, igdb: array<int,int>, psstore: array<int,int>}
     */
    protected function loadSpotlightToplistRankMaps(int $limitPerProvider = 80): array
    {
        if (! $this->hasTable('provider_toplists') || ! $this->hasTable('provider_toplist_items')) {
            return ['rawg' => [], 'igdb' => [], 'psstore' => []];
        }

        $rawgToplistId = $this->resolveSpotlightToplistId('rawg');
        $igdbToplistId = $this->resolveSpotlightToplistId('igdb');
        $psstoreToplistId = $this->resolveSpotlightToplistId('psstore');

        $rawg = $rawgToplistId
            ? DB::table('provider_toplist_items')
                ->where('provider_toplist_id', $rawgToplistId)
                ->orderBy('rank')
                ->limit($limitPerProvider)
                ->pluck('rank', 'product_id')
                ->mapWithKeys(static fn ($rank, $productId) => [(int) $productId => (int) $rank])
                ->all()
            : [];

        $igdb = $igdbToplistId
            ? DB::table('provider_toplist_items')
                ->where('provider_toplist_id', $igdbToplistId)
                ->orderBy('rank')
                ->limit($limitPerProvider)
                ->pluck('rank', 'product_id')
                ->mapWithKeys(static fn ($rank, $productId) => [(int) $productId => (int) $rank])
                ->all()
            : [];

        $psstore = $psstoreToplistId
            ? DB::table('provider_toplist_items')
                ->where('provider_toplist_id', $psstoreToplistId)
                ->orderBy('rank')
                ->limit($limitPerProvider)
                ->pluck('rank', 'product_id')
                ->mapWithKeys(static fn ($rank, $productId) => [(int) $productId => (int) $rank])
                ->all()
            : [];

        return [
            'rawg' => $rawg,
            'igdb' => $igdb,
            'psstore' => $psstore,
        ];
    }

    protected function resolveSpotlightToplistId(string $providerKey): ?int
    {
        if (! $this->hasTable('provider_toplists')) {
            return null;
        }

        // Prefer monthly lists, then fall back to the newest list of any type.
        $monthly = DB::table('provider_toplists')
            ->where('provider_key', $providerKey)
            ->where('list_type', 'top_monthly')
            ->orderByDesc('snapshot_at')
            ->orderByDesc('period_start')
            ->value('id');

        if (is_numeric($monthly)) {
            return (int) $monthly;
        }

        $any = DB::table('provider_toplists')
            ->where('provider_key', $providerKey)
            ->orderByDesc('snapshot_at')
            ->orderByDesc('period_start')
            ->value('id');

        return is_numeric($any) ? (int) $any : null;
    }

    /**
     * Extract provider popularity ranks from the seeded metadata sources.
     *
     * @return array{rawg:?int, igdb:?int, best_rank:?int}
     */
    protected function spotlightProviderRanks(Product $product): array
    {
        $metadata = (array) ($product->metadata ?? []);
        $sources = (array) ($metadata['sources'] ?? []);

        $rawgRank = data_get($sources, 'rawg.popularity_rank');
        $igdbRank = data_get($sources, 'igdb.popularity_rank');

        $rawgRank = is_numeric($rawgRank) ? (int) $rawgRank : null;
        $igdbRank = is_numeric($igdbRank) ? (int) $igdbRank : null;

        $best = null;
        foreach ([$rawgRank, $igdbRank] as $rank) {
            if ($rank === null || $rank <= 0) {
                continue;
            }
            $best = $best === null ? $rank : min($best, $rank);
        }

        return [
            'rawg' => $rawgRank,
            'igdb' => $igdbRank,
            'best_rank' => $best,
        ];
    }

    protected function spotlightCanonicalKey(Product $product): string
    {
        $igdb = data_get($product->external_ids, 'igdb');
        if (is_numeric($igdb)) {
            return 'igdb:'.(int) $igdb;
        }

        $slug = is_string($product->slug ?? null) ? trim((string) $product->slug) : '';
        if ($slug !== '') {
            return 'slug:'.strtolower($slug);
        }

        $name = is_string($product->name ?? null) ? trim((string) $product->name) : '';
        if ($name !== '') {
            return 'name:'.Str::slug($name, '-');
        }

        return 'id:'.(int) $product->id;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $collection
     * @return Collection<int, array<string, mixed>>
     */
    protected function dedupeSpotlightCollection(Collection $collection): Collection
    {
        if ($collection->isEmpty()) {
            return $collection;
        }

        $placeholder = asset('images/placeholders/game-cover.svg');

        $deduped = $collection
            ->groupBy(static fn (array $item) => (string) ($item['canonical_key'] ?? ('id:'.(string) ($item['id'] ?? '0'))))
            ->map(function (Collection $group) use ($placeholder): array {
                return $group
                    ->sort(function (array $a, array $b) use ($placeholder): int {
                        // Prefer items with a trailer, then non-placeholder images, then best score.
                        $trailA = (int) (! empty($a['trailer_url']));
                        $trailB = (int) (! empty($b['trailer_url']));
                        if ($trailA !== $trailB) {
                            return $trailB <=> $trailA;
                        }

                        $imgA = (string) ($a['image'] ?? '');
                        $imgB = (string) ($b['image'] ?? '');
                        $hasImgA = (int) ($imgA !== '' && $imgA !== $placeholder);
                        $hasImgB = (int) ($imgB !== '' && $imgB !== $placeholder);
                        if ($hasImgA !== $hasImgB) {
                            return $hasImgB <=> $hasImgA;
                        }

                        // Prefer the best provider rank (lower is better) when available.
                        $rankA = is_numeric($a['_spotlight_best_rank'] ?? null) ? (int) $a['_spotlight_best_rank'] : PHP_INT_MAX;
                        $rankB = is_numeric($b['_spotlight_best_rank'] ?? null) ? (int) $b['_spotlight_best_rank'] : PHP_INT_MAX;
                        $hasRankA = (int) ($rankA !== PHP_INT_MAX);
                        $hasRankB = (int) ($rankB !== PHP_INT_MAX);
                        if ($hasRankA !== $hasRankB) {
                            return $hasRankB <=> $hasRankA;
                        }
                        if ($rankA !== $rankB) {
                            return $rankA <=> $rankB;
                        }

                        $scoreA = (float) data_get($a, 'spotlight_score.total', 0);
                        $scoreB = (float) data_get($b, 'spotlight_score.total', 0);
                        if ($scoreA !== $scoreB) {
                            return $scoreB <=> $scoreA;
                        }

                        $popA = is_numeric($a['popularity_score'] ?? null) ? (float) $a['popularity_score'] : 0.0;
                        $popB = is_numeric($b['popularity_score'] ?? null) ? (float) $b['popularity_score'] : 0.0;
                        if ($popA !== $popB) {
                            return $popB <=> $popA;
                        }

                        // Stable tie-breaker.
                        return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
                    })
                    ->first() ?? [];
            })
            ->values()
            ->filter(static fn (array $item): bool => ! empty($item));

        return $deduped
            ->map(static function (array $item): array {
                unset($item['canonical_key']);

                return $item;
            });
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<int, string>
     */
    protected function spotlightCoverImagesFromSpatie(Collection $products): array
    {
        $covers = [];

        foreach ($products as $product) {
            if (! $product instanceof Product) {
                continue;
            }

            $mediaSet = ProductMediaResolver::resolve($product);
            $best = $this->selectBestCoverImage($mediaSet->images);

            if (! $best) {
                continue;
            }

            $url = $best->thumbnail ?: $best->url;
            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            $covers[(int) $product->id] = $url;
        }

        return $covers;
    }

    /**
     * @param  int[]  $productIds
     * @return array<int, string>
     */
    protected function spotlightCoverImagesFromCrossReferences(array $productIds): array
    {
        return [];

        $productIds = array_values(array_unique(array_filter(array_map(static fn ($id) => is_numeric($id) ? (int) $id : null, $productIds))));

        if ($productIds === []) {
            return [];
        }

        // Prefer the persisted cross-reference table when available.
        // Building the runtime referencer can be expensive (large file parsing + DB scans), and
        // we don't want to do that on a web request just to fill a fallback cover image.
        if (! $this->shouldUseRuntimeCrossReferences() && $this->hasTable('cross_reference_entries')) {
            $products = Product::query()
                ->select(['id', 'name'])
                ->whereIn('id', $productIds)
                ->get();

            /** @var array<int, string> $keysByProductId */
            $keysByProductId = [];

            foreach ($products as $product) {
                if (! $product instanceof Product) {
                    continue;
                }

                $key = $this->normalizeCrossReferenceName($product->name);
                if ($key === null) {
                    continue;
                }

                $keysByProductId[(int) $product->id] = $key;
            }

            if ($keysByProductId === []) {
                return [];
            }

            $keys = array_values(array_unique(array_values($keysByProductId)));

            $entries = CrossReferenceEntry::query()
                ->select(['normalized_key', 'image_url'])
                ->whereIn('normalized_key', $keys)
                ->get();

            $imageByKey = [];
            foreach ($entries as $entry) {
                if (! $entry instanceof CrossReferenceEntry) {
                    continue;
                }

                $normalized = is_string($entry->normalized_key ?? null) ? trim((string) $entry->normalized_key) : '';
                $image = is_string($entry->image_url ?? null) ? trim((string) $entry->image_url) : '';

                if ($normalized === '' || $image === '') {
                    continue;
                }

                $imageByKey[$normalized] = $image;
            }

            if ($imageByKey === []) {
                return [];
            }

            $images = [];
            foreach ($keysByProductId as $productId => $key) {
                $image = $imageByKey[$key] ?? null;
                if (! is_string($image) || trim($image) === '') {
                    continue;
                }

                $images[(int) $productId] = $image;
            }

            return $images;
        }

        $wanted = array_fill_keys($productIds, true);
        $placeholderNeedle = '/images/placeholders/game-cover.svg';

        try {
            /** @var PriceCrossReferencer $referencer */
            $referencer = app(PriceCrossReferencer::class);
            $rows = $referencer->build();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }

        if ($rows->isEmpty()) {
            return [];
        }

        $images = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $pid = $row['product_id'] ?? null;
            $pid = is_numeric($pid) ? (int) $pid : null;

            if ($pid === null || ! isset($wanted[$pid]) || isset($images[$pid])) {
                continue;
            }

            $image = $row['image'] ?? null;
            if (! is_string($image) || trim($image) === '') {
                continue;
            }

            // Ignore placeholder-only images; we only want a meaningful cross-reference fallback.
            if (str_contains($image, $placeholderNeedle)) {
                continue;
            }

            $images[$pid] = $image;
        }

        return $images;
    }

    /**
     * Normalize a product name to match {@see PriceCrossReferencer}'s normalized keys.
     */
    protected function normalizeCrossReferenceName(?string $name): ?string
    {
        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        $clean = preg_replace('/(\[[^\]]*\]|\([^)]*\))/u', ' ', $name) ?? $name;
        $normalized = Str::of($clean)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/u', ' ')
            ->squish()
            ->value();

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * Pick a stable "cover" image from the resolved media set.
     *
     * @param  Collection<int, ImageMediaItem>  $images
     */
    protected function selectBestCoverImage(Collection $images): ?ImageMediaItem
    {
        if ($images->isEmpty()) {
            return null;
        }

        $nonScreenshots = $images
            ->filter(fn ($img) => $img instanceof ImageMediaItem)
            ->filter(function (ImageMediaItem $img): bool {
                $kind = strtolower(trim((string) ($img->kind ?? '')));
                if ($kind === '') {
                    return true;
                }

                if ($kind === 'screenshot') {
                    return false;
                }

                return ! str_contains($kind, 'screenshot');
            });

        // Strict policy: screenshots are allowed only in galleries.
        // If we have no non-screenshot candidates, return null and let callers fall back to
        // trailer thumbnails/placeholders.
        if ($nonScreenshots->isEmpty()) {
            return null;
        }

        $candidates = $nonScreenshots;

        return $candidates
            ->sort(function (ImageMediaItem $a, ImageMediaItem $b): int {
                $rankA = $this->coverKindRankFromDto($a);
                $rankB = $this->coverKindRankFromDto($b);
                if ($rankA !== $rankB) {
                    return $rankB <=> $rankA;
                }

                $qualityA = is_numeric($a->quality ?? null) ? (float) $a->quality : null;
                $qualityB = is_numeric($b->quality ?? null) ? (float) $b->quality : null;
                if ($qualityA !== $qualityB) {
                    return ($qualityB ?? -1.0) <=> ($qualityA ?? -1.0);
                }

                $fetchedA = is_string($a->fetchedAt ?? null) ? strtotime((string) $a->fetchedAt) ?: 0 : 0;
                $fetchedB = is_string($b->fetchedAt ?? null) ? strtotime((string) $b->fetchedAt) ?: 0 : 0;
                if ($fetchedA !== $fetchedB) {
                    return $fetchedB <=> $fetchedA;
                }

                return (int) $b->id <=> (int) $a->id;
            })
            ->first();
    }

    protected function coverKindRankFromDto(ImageMediaItem $item): int
    {
        $kind = strtolower(trim((string) ($item->kind ?? '')));

        return match ($kind) {
            'cover', 'background', 'poster' => 400,
            'art', 'artwork', 'promo', 'promotional', 'banner' => 300,
            'logo', 'icon' => 200,
            '' => 100,
            default => 150,
        };
    }

    /**
     * Build a Top 20 spotlight list from external providers (IGDB/RAWG/TGDB mirror)
     * when the local DB has no candidate spotlight entries yet.
     *
     * @return PresentedProductData[]
     */
    protected function bootstrapTopSpotlight(): array
    {
        try {
            /** @var \App\Services\Catalogue\TopGamesBootstrapService $svc */
            $svc = app(\App\Services\Catalogue\TopGamesBootstrapService::class);

            /** @var PresentedProductData[] $items */
            $items = $this->compareCache()->remember('compare:spotlight-bootstrap:v1', now()->addMinutes(50), fn () => $svc->top(50));

            return $items;
        } catch (\Throwable $e) {
            // Best-effort only; if providers fail or are unconfigured, return empty
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function transformGallery(Product $product): array
    {
        $mediaSet = ProductMediaResolver::resolve($product);

        $items = collect();

        // Prefer to inject a playable trailer first
        $primaryTrailer = $mediaSet->trailers()->first();
        if ($primaryTrailer) {
            // Get the best available URL for the video
            $embedUrl = $primaryTrailer->embedUrl;
            $originalUrl = $primaryTrailer->url;

            $videoUrl = null;

            // Priority 1: If embedUrl is a YouTube embed, use it directly
            if (is_string($embedUrl) && str_contains($embedUrl, 'youtube.com/embed/')) {
                $videoUrl = $embedUrl;
            }
            // Priority 2: Check if original URL is YouTube and convert to embed
            elseif (is_string($originalUrl) && str_contains($originalUrl, 'youtube.com/watch')) {
                parse_str(parse_url($originalUrl, PHP_URL_QUERY) ?: '', $params);
                $videoId = $params['v'] ?? null;
                if ($videoId) {
                    $videoUrl = "https://www.youtube.com/embed/{$videoId}";
                }
            } elseif (is_string($originalUrl) && preg_match('/youtu\.be\/([a-zA-Z0-9_-]+)/', $originalUrl, $matches)) {
                $videoUrl = "https://www.youtube.com/embed/{$matches[1]}";
            }
            // Priority 3: For direct video files (webm, mp4, etc.), use the URL directly without proxy
            // Iframes can load these directly from external sources like Wikimedia Commons
            else {
                $playSrc = $embedUrl ?: $originalUrl;
                if (is_string($playSrc) && $playSrc !== '') {
                    $videoUrl = $playSrc;
                }
            }

            if ($videoUrl !== null) {
                $items->push(array_filter([
                    'id' => $primaryTrailer->id,
                    'type' => 'video',
                    'url' => $videoUrl,
                    'thumbnail' => $primaryTrailer->thumbnail,
                    'title' => $primaryTrailer->title,
                    'source' => $primaryTrailer->attribution ?? $primaryTrailer->source,
                    'duration_seconds' => $primaryTrailer->durationSeconds,
                    'ordinal' => $primaryTrailer->ordinal,
                    'fetched_at' => $primaryTrailer->fetchedAt,
                ], static fn ($value) => $value !== null));
            }
        }

        // Append image gallery items
        $imageItems = $mediaSet->gallery()
            ->map(static function (ImageMediaItem $item): ?array {
                $url = trim($item->url);

                if ($url === '') {
                    return null;
                }

                $thumbnail = is_string($item->thumbnail) ? trim($item->thumbnail) : null;

                $payload = [
                    'id' => $item->id,
                    'type' => 'image',
                    'url' => $url,
                    'thumbnail' => $thumbnail !== '' ? $thumbnail : null,
                    'title' => $item->title !== '' ? $item->title : null,
                    'source' => $item->source !== '' ? $item->source : null,
                    'license' => $item->licenseUrl ?? $item->license,
                    'attribution' => $item->attribution,
                    'is_primary' => $item->isPrimary,
                    'quality_score' => $item->quality !== null ? round((float) $item->quality, 3) : null,
                    'width' => $item->width,
                    'height' => $item->height,
                    'kind' => $item->kind,
                    'ordinal' => $item->ordinal,
                    'fetched_at' => $item->fetchedAt,
                ];

                return array_filter($payload, static fn ($value) => $value !== null);
            })
            ->filter()
            ->values();

        return $items->concat($imageItems)->values()->all();
    }

    protected function base64UrlEncode(string $value): string
    {
        $encoded = base64_encode($value);

        return rtrim(strtr($encoded, '+/', '-_'), '=');
    }

    protected function guessVideoExtension(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, ['mp4', 'm4v', 'webm', 'mov'], true) ? $ext : 'mp4';
    }

    /**
     * @param  array<string, mixed>  $scoreContext
     * @return string[]
     */
    protected function resolvePlatformLabels(Product $product, array $scoreContext): array
    {
        $labels = $scoreContext['platform_labels'] ?? null;

        if (is_array($labels) && ! empty($labels)) {
            return collect($labels)
                ->map(static fn ($value) => strtoupper(trim((string) $value)))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $platforms = $product->getRelationValue('platforms');

        if ($platforms instanceof Collection && $platforms->isNotEmpty()) {
            return $platforms
                ->pluck('name')
                ->filter()
                ->map(static fn ($value) => strtoupper(trim((string) $value)))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $platform = $product->platform;

        return $platform ? [strtoupper((string) $platform)] : [];
    }

    /**
     * @param  PresentedProductData[]  $spotlight
     */
    protected function resolveInitialProduct(array $spotlight): ?PresentedProductData
    {
        if (! $this->hasTable('products')) {
            return null;
        }
        $candidate = $spotlight[0] ?? null;

        if ($candidate instanceof PresentedProductData) {
            return $candidate;
        }

        /**
         * @var array<string, mixed>|null $payload
         */
        $payload = $this->compareCache()->remember('compare:initial-product', now()->addMinutes(10), function () {
            $hasLegacyMedia = $this->hasTable('product_media');

            $query = Product::query()
                ->select(['id', 'name', 'slug', 'platform', 'category', 'release_date', 'updated_at'])
                ->with([
                    'skuRegions:id,product_id,region_code',
                ]);

            if ($hasLegacyMedia) {
                $query->with([
                    'productMedia' => fn ($relation) => $relation
                        ->orderByRaw("CASE WHEN media_type = 'video' THEN 0 ELSE 1 END")
                        ->orderByDesc('fetched_at')
                        ->orderByDesc('id')
                        ->limit(12),
                ])->whereHas('productMedia', fn ($relation) => $relation->where('media_type', 'image'));
            } else {
                $query->with([
                    'videoGames' => fn ($relation) => $relation
                        ->select([
                            'video_games.id',
                            'video_games.video_game_title_id',
                            'video_games.name as title',
                            'video_games.updated_at as last_synced_at',
                        ])
                        ->orderByDesc('video_games.updated_at'),
                ]);
            }

            $product = $query
                ->orderByDesc('release_date')
                ->orderByDesc('updated_at')
                ->first();

            if (! $product) {
                return null;
            }

            $aggregateCollection = ProductPresenter::aggregateMap([$product]);
            $aggregateSet = $aggregateCollection->get($product->id);

            $presented = ProductPresenter::present($product, $aggregateSet);

            return ! empty($presented['image']) ? $presented : null;
        });

        return is_array($payload) ? PresentedProductData::fromArray($payload) : null;
    }

    /**
     * @return string[]
     */
}
