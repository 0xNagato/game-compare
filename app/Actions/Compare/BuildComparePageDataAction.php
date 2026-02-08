<?php

namespace App\Actions\Compare;

use App\Actions\Compare\Concerns\HandlesCompareMatches;
use App\Actions\Compare\Concerns\HandlesCompareSpotlight;
use App\DataTransferObjects\ComparePageData;
use App\DataTransferObjects\PresentedProductData;
use App\Services\Compare\SpotlightProductScorer;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class BuildComparePageDataAction
{
    use HandlesCompareMatches;
    use HandlesCompareSpotlight;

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
