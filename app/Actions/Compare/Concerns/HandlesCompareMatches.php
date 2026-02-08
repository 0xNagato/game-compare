<?php

declare(strict_types=1);

namespace App\Actions\Compare\Concerns;

use App\Models\CrossReferenceEntry;
use App\Models\PriceSeriesAggregate;
use App\Models\Product;
use App\Models\SkuRegion;
use App\Services\Catalogue\PriceCrossReferencer;
use App\Services\Media\ProductMediaResolver;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait HandlesCompareMatches
{
    /**
     * @return string[]
     */
    protected function loadRegionOptions(): array
    {
        /**
         * @var array<int, string> $regionCodes
         */
        $regionCodes = $this->compareCache()->remember('compare:regions', now()->addHours(6), function () {
            $regions = collect();

            if ($this->hasTable('sku_regions')) {
                $regions = SkuRegion::query()
                    ->select('region_code')
                    ->distinct()
                    ->orderBy('region_code')
                    ->pluck('region_code');
            }

            if ($regions->isEmpty() && $this->hasTable('price_series_aggregates')) {
                $regions = PriceSeriesAggregate::query()
                    ->select('region_code')
                    ->distinct()
                    ->orderBy('region_code')
                    ->pluck('region_code');
            }

            return $regions
                ->map(static fn ($code) => strtoupper((string) $code))
                ->filter()
                ->unique()
                ->values()
                ->all();
        });

        return array_values($regionCodes);
    }

    protected function loadCrossReferenceStats(): array
    {
        return $this->emptyCrossReferenceStats();

        if ($this->shouldUseRuntimeCrossReferences()) {
            return $this->loadCrossReferenceStatsFromRuntime();
        }

        return $this->loadCrossReferenceStatsFromDatabase();
    }

    /**
     * Load cross-reference stats from actual database pricing tables.
     *
     * @return array{total:int,digital:int,physical:int,both:int,platforms:string[],currencies:string[],generated_at:string,displayed:int,display_limit:int|null}
     */
    protected function loadCrossReferenceStatsFromDatabase(): array
    {
        $cacheKey = 'compare:stats:db:v3';

        $cached = $this->compareCache()->get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        // Count products with active pricing
        $total = Product::query()
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('sku_regions')
                    ->whereColumn('sku_regions.product_id', 'products.id')
                    ->where('sku_regions.is_active', true);
            })
            ->count();

        $digital = Product::query()
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('sku_regions')
                    ->whereColumn('sku_regions.product_id', 'products.id')
                    ->where('sku_regions.is_active', true);
            })
            ->count();

        // Get distinct platforms
        $platforms = DB::table('products')
            ->join('game_platform', 'products.id', '=', 'game_platform.product_id')
            ->join('platforms', 'game_platform.platform_id', '=', 'platforms.id')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('sku_regions')
                    ->whereColumn('sku_regions.product_id', 'products.id')
                    ->where('sku_regions.is_active', true);
            })
            ->distinct()
            ->pluck('platforms.family')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        // Get distinct currencies
        $currencies = DB::table('sku_regions')
            ->join('currencies', 'sku_regions.currency_id', '=', 'currencies.id')
            ->where('sku_regions.is_active', true)
            ->distinct()
            ->pluck('currencies.code')
            ->map(fn ($code) => strtoupper((string) $code))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $computed = [
            'total' => $total,
            'digital' => $digital,
            'physical' => 0, // Physical pricing not yet implemented
            'both' => 0,
            'platforms' => $platforms,
            'currencies' => $currencies,
            'generated_at' => now()->toIso8601String(),
            'displayed' => 0,
            'display_limit' => null,
        ];

        $this->compareCache()->put($cacheKey, $computed, now()->addHours(6));

        return $computed;
    }

    /**
     * Runtime cross-reference stats (backed by {@see PriceCrossReferencer}).
     *
     * @return array{total:int,digital:int,physical:int,both:int,platforms:string[],currencies:string[],generated_at:string,displayed:int,display_limit:int|null}
     */
    protected function loadCrossReferenceStatsFromRuntime(): array
    {
        $cacheKey = 'compare:stats:runtime:v1';

        $cached = $this->compareCache()->get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            /** @var PriceCrossReferencer $referencer */
            $referencer = app(PriceCrossReferencer::class);
            $rows = $referencer->build();
        } catch (\Throwable $e) {
            report($e);

            return $this->emptyCrossReferenceStats();
        }

        if ($rows->isEmpty()) {
            return $this->emptyCrossReferenceStats();
        }

        $matches = $rows
            ->map(fn (array $row): array => $this->presentRuntimeCrossReferenceRow($row))
            ->values()
            ->all();

        $computed = [
            'total' => count($matches),
            'digital' => count(array_filter($matches, static fn (array $m): bool => (bool) ($m['has_digital'] ?? false))),
            'physical' => count(array_filter($matches, static fn (array $m): bool => (bool) ($m['has_physical'] ?? false))),
            'both' => count(array_filter($matches, static fn (array $m): bool => (bool) ($m['has_digital'] ?? false) && (bool) ($m['has_physical'] ?? false))),
            'platforms' => $this->extractPlatformFilters($matches),
            'currencies' => $this->extractCurrencyFilters($matches),
            'generated_at' => now()->toIso8601String(),
            'displayed' => 0,
            'display_limit' => null,
        ];

        $this->compareCache()->put($cacheKey, $computed, now()->addMinutes(20));

        return $computed;
    }

    /**
     * Extract distinct values from a text column containing a JSON array.
     *
     * `cross_reference_entries.platforms` / `currencies` are stored as TEXT (JSON-encoded arrays).
     * We defensively treat non-array payloads as empty.
     *
     * @return string[]
     */
    protected function distinctJsonTextArrayValuesFromCrossReferences(string $column, bool $upper = false): array
    {
        if (! in_array($column, ['platforms', 'currencies'], true)) {
            throw new \InvalidArgumentException('Unsupported column for extraction.');
        }

        // Note: platforms/currencies are TEXT columns with JSON arrays.
        // Cast to jsonb only when it looks like an array to avoid most cast failures.
        $selectValue = $upper ? 'upper(value)' : 'value';

        try {
            /** @var array<int, object{value: string|null}> $rows */
            $rows = DB::select(
                "select distinct {$selectValue} as value\n".
                "from cross_reference_entries\n".
                "cross join lateral jsonb_array_elements_text(\n".
                "  case\n".
                "    when {$column} is null then '[]'::jsonb\n".
                "    when {$column} ~ '^\\s*\\[' then {$column}::jsonb\n".
                "    else '[]'::jsonb\n".
                "  end\n".
                ") as value\n".
                'order by value'
            );
        } catch (\Throwable $e) {
            report($e);

            return [];
        }

        return collect($rows)
            ->map(static fn ($row) => is_string($row->value ?? null) ? trim((string) $row->value) : '')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function loadPrioritizedMatches(?int $limit): array
    {
        if ($this->shouldUseRuntimeCrossReferences()) {
            return $this->loadPrioritizedMatchesFromRuntime($limit);
        }

        // Title-centric approach: query video_game_titles as primary entity.
        return $this->loadPrioritizedMatchesFromTitles($limit);
    }

    /**
     * Load prioritized matches from actual database pricing tables.
     * This replaces the old cross-reference system with live price data.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadPrioritizedMatchesFromDatabase(?int $limit): array
    {
        $limit = $limit !== null ? max(50, $limit) : null;
        $cacheKey = $limit ? sprintf('compare:matches:db:%d:v3', $limit) : 'compare:matches:db:all:v3';

        return $this->compareCache()->remember($cacheKey, now()->addMinutes(10), function () use ($limit): array {
            // Temporarily increase execution time for cache building
            $previousLimit = ini_get('max_execution_time');
            set_time_limit(300); // 5 minutes for cache warmup

            try {
                // Use chunked loading to handle thousands of price points without timeouts
                $matches = collect();
                $chunkSize = 5; // Process products in very small batches

                $baseQuery = Product::query()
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
                    ])
                    ->whereExists(function ($query) {
                        $query->select(DB::raw(1))
                            ->from('sku_regions')
                            ->whereColumn('sku_regions.product_id', 'products.id')
                            ->where('sku_regions.is_active', true);
                    })
                    ->orderByDesc('popularity_score')
                    ->orderByDesc('rating')
                    ->orderByDesc('release_date');

                if ($limit) {
                    $baseQuery->limit($limit);
                }

                // Get product IDs first
                $productIds = $baseQuery->pluck('id');

                // Process in chunks to avoid memory/timeout issues
                $productIds->chunk($chunkSize)->each(function ($chunk) use (&$matches) {
                    $products = Product::query()
                        ->whereIn('id', $chunk)
                        ->with([
                            'platforms:id,name,code,family',
                            'skuRegions' => fn ($q) => $q
                                ->where('is_active', true)
                                ->with([
                                    'latestPrice',
                                    'currency:id,code,symbol',
                                    'country:id,code,name',
                                ]),
                        ])
                        ->get();

                    // Batch-resolve media for this chunk
                    ProductMediaResolver::resolveMany($products, true);

                    $chunkMatches = $products
                        ->map(fn (Product $product): array => $this->presentProductAsCompareMatch($product))
                        ->filter(fn (array $match): bool => $match['has_digital'] || $match['has_physical']);

                    $matches = $matches->concat($chunkMatches);
                });

                return $matches->values()->all();
            } finally {
                // Restore previous execution time limit
                set_time_limit((int) $previousLimit);
            }
        });
    }

    /**
     * Load prioritized matches using video_game_titles as the primary entity.
     * This provides a cleaner title-centric approach where one title shows
     * pricing across all platform variants.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadPrioritizedMatchesFromTitles(?int $limit): array
    {
        $limit = $limit !== null ? max(50, $limit) : null;
        $cacheKey = $limit ? sprintf('compare:matches:titles:%d:v4', $limit) : 'compare:matches:titles:all:v4';

        return $this->compareCache()->remember($cacheKey, now()->addMinutes(10), function () use ($limit): array {
            // Temporarily increase execution time for cache building
            $previousLimit = ini_get('max_execution_time');
            set_time_limit(300); // 5 minutes for cache warmup

            try {
                $matches = collect();
                $chunkSize = 5; // Process titles in very small batches

                // Query video_game_titles with their related video_games and pricing
                // IMPORTANT: Only include titles that have videos AND cover images
                $baseQuery = \App\Models\VideoGameTitle::query()
                    ->select([
                        'video_game_titles.id',
                        'video_game_titles.raw_title',
                        'video_game_titles.normalized_title',
                        'video_game_titles.video_game_id',
                        // Extract user rating from video_games metadata (IGDB aggregated_rating)
                        DB::raw("COALESCE(
                            CAST(video_games.metadata->'sources'->'igdb'->>'aggregated_rating' AS FLOAT),
                            CAST(video_games.metadata->'sources'->'rawg'->>'rating' AS FLOAT) * 20,
                            CAST(products.metadata->'sources'->'igdb'->>'aggregated_rating' AS FLOAT),
                            products.popularity_score,
                            products.rating,
                            0
                        ) as user_rating"),
                    ])
                    ->join('video_games', 'video_game_titles.video_game_id', '=', 'video_games.id')
                    ->join('products', 'video_games.product_id', '=', 'products.id')
                    ->whereExists(function ($query) {
                        $query->select(DB::raw(1))
                            ->from('sku_regions')
                            ->whereColumn('sku_regions.product_id', 'products.id')
                            ->where('sku_regions.is_active', true);
                    })
                    ->whereRaw("(products.metadata->'sources'->'igdb'->>'videos') IS NOT NULL")
                    ->whereRaw("json_array_length(products.metadata->'sources'->'igdb'->'videos') > 0")
                    // Require cover/artwork in metadata (screenshots array must have at least one entry)
                    ->whereRaw("(
                        (products.metadata->'sources'->'igdb'->>'cover') IS NOT NULL
                        OR json_array_length(COALESCE(products.metadata->'sources'->'igdb'->'screenshots', '[]'::json)) > 0
                    )")
                    ->groupBy('video_game_titles.id', 'video_game_titles.raw_title', 'video_game_titles.normalized_title', 'video_game_titles.video_game_id', 'video_games.id', 'products.id', 'products.popularity_score', 'products.rating', 'products.release_date')
                    ->orderByDesc('user_rating')
                    ->orderByDesc('products.release_date');

                if ($limit) {
                    $baseQuery->limit($limit);
                }

                // Get title IDs first
                $titleIds = $baseQuery->pluck('video_game_titles.id');

                // Process in chunks to avoid memory/timeout issues
                $titleIds->chunk($chunkSize)->each(function ($chunk) use (&$matches) {
                    $titles = \App\Models\VideoGameTitle::query()
                        ->whereIn('id', $chunk)
                        ->with([
                            'videoGame.product' => fn ($q) => $q->with([
                                'platforms:id,name,code,family',
                                'skuRegions' => fn ($q) => $q
                                    ->where('is_active', true)
                                    ->with([
                                        'latestPrice',
                                        'currency:id,code,symbol',
                                        'country:id,code,name',
                                    ]),
                            ]),
                        ])
                        ->get();

                    // Batch-resolve media for all products
                    $products = $titles->map(fn ($title) => $title->videoGame?->product)->filter();
                    ProductMediaResolver::resolveMany($products, true);

                    $chunkMatches = $titles
                        ->map(fn (\App\Models\VideoGameTitle $title): ?array => $this->presentTitleAsCompareMatch($title))
                        ->filter()
                        ->filter(fn (array $match): bool => $match['has_digital'] || $match['has_physical']);

                    $matches = $matches->concat($chunkMatches);
                });

                return $matches->values()->all();
            } finally {
                // Restore previous execution time limit
                set_time_limit((int) $previousLimit);
            }
        });
    }

    /**
     * Present a VideoGameTitle with its pricing data as a compare match entry.
     *
     * @return array<string, mixed>|null
     */
    protected function presentTitleAsCompareMatch(\App\Models\VideoGameTitle $title): ?array
    {
        $videoGame = $title->videoGame;
        if (! $videoGame || ! $videoGame->product) {
            return null;
        }

        $product = $videoGame->product;
        $media = ProductMediaResolver::resolve($product);
        $cover = $media->primaryCoverImage();

        // Load videos from product metadata and convert YouTube URLs to embed format
        $videos = collect($product->metadata['sources']['igdb']['videos'] ?? [])
            ->map(function ($video) {
                $url = $video['url'] ?? null;

                // Convert YouTube watch URLs to embed URLs for iframe playback
                if ($url && str_contains($url, 'youtube.com/watch')) {
                    parse_str(parse_url($url, PHP_URL_QUERY), $params);
                    $videoId = $params['v'] ?? null;
                    if ($videoId) {
                        $url = "https://www.youtube.com/embed/{$videoId}";
                    }
                } elseif ($url && preg_match('/youtu\.be\/([a-zA-Z0-9_-]+)/', $url, $matches)) {
                    // Handle youtu.be short URLs
                    $url = "https://www.youtube.com/embed/{$matches[1]}";
                }

                return [
                    'url' => $url,
                    'provider' => 'youtube',
                    'type' => 'video',
                    'title' => $video['name'] ?? null,
                    'thumbnail_url' => $video['thumbnail_url'] ?? null,
                ];
            })
            ->filter(fn ($video) => ! empty($video['url']))
            ->take(5)
            ->values()
            ->all();

        // Group SKU regions by region/currency
        $skuRegions = $product->skuRegions;
        $digitalOffers = collect();
        $currencies = collect();

        foreach ($skuRegions as $skuRegion) {
            $latestPrice = $skuRegion->latestPrice;
            if (! $latestPrice) {
                continue;
            }

            $currencyCode = $skuRegion->currency?->code ?? 'USD';
            $currencies->push($currencyCode);

            $digitalOffers->push([
                'region' => $skuRegion->region_code,
                'currency' => $currencyCode,
                'amount' => (float) $latestPrice->fiat_amount,
                'btc_value' => (float) $latestPrice->btc_value,
                'retailer' => $skuRegion->retailer,
                'url' => $skuRegion->metadata['url'] ?? null,
            ]);
        }

        // Find best (lowest) digital price
        $bestDigital = $digitalOffers->sortBy('btc_value')->first();

        // Group offers by currency and find best price per currency
        $currencyPrices = $digitalOffers->groupBy('currency')->map(function ($offers, $currencyCode) {
            $bestOffer = $offers->sortBy('btc_value')->first();

            return [
                'code' => $currencyCode,
                'symbol' => $this->getCurrencySymbol($currencyCode),
                'amount' => $bestOffer['amount'],
                'formatted' => number_format($bestOffer['amount'], 2),
            ];
        })->values()->all();

        // Build digital pricing payload
        $digitalPayload = [
            'best' => $bestDigital,
            'offers' => $digitalOffers->values()->all(),
            'currencies' => $currencyPrices,
        ];

        // Platform labels
        $platformLabels = $product->platforms->pluck('family')->unique()->filter()->values()->all();

        // Extract rating from metadata - prioritize video_games metadata over product metadata
        $rating = null;
        if (isset($videoGame->metadata['sources']['igdb']['aggregated_rating'])) {
            $rating = $videoGame->metadata['sources']['igdb']['aggregated_rating'];
        } elseif (isset($videoGame->metadata['sources']['rawg']['rating'])) {
            // RAWG rating is 0-5 scale, convert to 0-100 for consistency
            $rating = $videoGame->metadata['sources']['rawg']['rating'] * 20;
        } elseif (isset($product->metadata['sources']['igdb']['aggregated_rating'])) {
            $rating = $product->metadata['sources']['igdb']['aggregated_rating'];
        } elseif (isset($product->metadata['user_rating'])) {
            $rating = $product->metadata['user_rating'];
        } elseif (isset($product->metadata['product_star_rating'])) {
            $rating = $product->metadata['product_star_rating'];
        } elseif ($product->rating) {
            $rating = $product->rating;
        }

        return [
            'product_id' => $product->id,
            'product_slug' => $product->slug,
            'title_id' => $title->id,
            'name' => $title->raw_title,  // Use title name instead of product name
            'normalized_title' => $title->normalized_title,
            'image' => $cover?->url ?? asset('images/placeholders/game-cover.svg'),
            'videos' => $videos,  // Include videos for playback
            'has_videos' => ! empty($videos),
            'has_digital' => $digitalOffers->isNotEmpty(),
            'has_physical' => false,
            'platforms' => $platformLabels,
            'currencies' => $currencies->unique()->values()->all(),
            'digital' => $digitalPayload,
            'physical' => [],
            'best_digital' => $bestDigital,
            'best_physical' => null,
            'rating' => $rating,
            'normalized_key' => $title->normalized_title ?? Str::slug($title->raw_title, '-'),
            'normalized' => $title->normalized_title ?? Str::slug($title->raw_title, '-'),
            'updated_at' => $product->updated_at?->toIso8601String() ?? now()->toIso8601String(),
        ];
    }

    /**
     * Present a Product with its pricing data as a compare match entry.
     *
     * @return array<string, mixed>
     */
    protected function presentProductAsCompareMatch(Product $product): array
    {
        $media = ProductMediaResolver::resolve($product);
        $cover = $media->primaryCoverImage();

        // Group SKU regions by region/currency
        $skuRegions = $product->skuRegions;
        $digitalOffers = collect();
        $currencies = collect();

        foreach ($skuRegions as $skuRegion) {
            $latestPrice = $skuRegion->latestPrice;
            if (! $latestPrice) {
                continue;
            }

            $currencyCode = $skuRegion->currency?->code ?? 'USD';
            $currencies->push($currencyCode);

            $digitalOffers->push([
                'region' => $skuRegion->region_code,
                'currency' => $currencyCode,
                'amount' => (float) $latestPrice->fiat_amount, // View expects 'amount' key
                'btc_value' => (float) $latestPrice->btc_value,
                'retailer' => $skuRegion->retailer,
                'url' => $skuRegion->metadata['url'] ?? null,
            ]);
        }

        // Find best (lowest) digital price
        $bestDigital = $digitalOffers->sortBy('btc_value')->first();

        // Group offers by currency and find best price per currency
        $currencyPrices = $digitalOffers->groupBy('currency')->map(function ($offers, $currencyCode) {
            $bestOffer = $offers->sortBy('btc_value')->first();

            return [
                'code' => $currencyCode,
                'symbol' => $this->getCurrencySymbol($currencyCode),
                'amount' => $bestOffer['amount'],
                'formatted' => number_format($bestOffer['amount'], 2),
            ];
        })->values()->all();

        // Build digital pricing payload
        $digitalPayload = [
            'best' => $bestDigital,
            'offers' => $digitalOffers->values()->all(),
            'currencies' => $currencyPrices,
        ];

        // Platform labels
        $platformLabels = $product->platforms->pluck('family')->unique()->filter()->values()->all();

        return [
            'product_id' => $product->id,
            'product_slug' => $product->slug,
            'name' => $product->name,
            'image' => $cover?->url ?? asset('images/placeholders/game-cover.svg'),
            'has_digital' => $digitalOffers->isNotEmpty(),
            'has_physical' => false, // Physical pricing not yet implemented
            'platforms' => $platformLabels,
            'currencies' => $currencies->unique()->values()->all(),
            'digital' => $digitalPayload,
            'physical' => [], // Physical pricing not yet implemented
            'best_digital' => $bestDigital,
            'best_physical' => null,
            'normalized_key' => Str::slug($product->name, '-'),
            'normalized' => Str::slug($product->name, '-'),
            'updated_at' => $product->updated_at?->toIso8601String() ?? now()->toIso8601String(),
        ];
    }

    /**
     * Get currency symbol for a currency code.
     */
    protected function getCurrencySymbol(string $code): string
    {
        return match (strtoupper($code)) {
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'JPY' => '¥',
            'CAD' => 'C$',
            'AUD' => 'A$',
            default => $code,
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function loadPrioritizedMatchesFromRuntime(?int $limit): array
    {
        $limit = $limit !== null ? max(50, $limit) : null;

        $cacheKey = $limit
            ? sprintf('compare:matches:runtime:%d:v1', $limit)
            : 'compare:matches:runtime:all:v1';

        return $this->compareCache()->remember($cacheKey, now()->addMinutes(10), function () use ($limit): array {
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

            $matches = $rows
                ->map(fn (array $row): array => $this->presentRuntimeCrossReferenceRow($row))
                ->sortBy([
                    [static fn (array $row) => (bool) ($row['has_digital'] ?? false), 'desc'],
                    [static fn (array $row) => (bool) ($row['has_physical'] ?? false), 'desc'],
                    [static fn (array $row) => strtolower((string) ($row['name'] ?? '')), 'asc'],
                ])
                ->values();

            if ($limit !== null) {
                $matches = $matches->take($limit);
            }

            return $matches->values()->all();
        });
    }

    /**
     * Normalize a runtime row from {@see PriceCrossReferencer} into the same payload shape
     * that the compare page expects from {@see CrossReferenceEntry}.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function presentRuntimeCrossReferenceRow(array $row): array
    {
        $digital = $row['digital'] ?? [];
        if (! is_array($digital)) {
            $digital = [];
        }

        $digitalCurrencies = [];

        if (isset($digital['currencies']) && is_array($digital['currencies'])) {
            $digital['currencies'] = array_values($digital['currencies']);
            $digitalCurrencies = collect($digital['currencies'])
                ->filter(fn ($item) => is_array($item) && is_string($item['code'] ?? null) && trim((string) $item['code']) !== '')
                ->map(fn (array $item) => strtoupper(trim((string) $item['code'])))
                ->unique()
                ->values()
                ->all();
        } else {
            $digital['currencies'] = [];
        }

        $physical = $row['physical'] ?? [];
        if (! is_array($physical)) {
            $physical = [];
        }

        $currencies = $digitalCurrencies;

        // Price guide rows are currently USD-based; surface USD for filtering when physical data exists.
        if (! empty($physical) && ! in_array('USD', $currencies, true)) {
            $currencies[] = 'USD';
        }

        $normalized = $row['normalized'] ?? null;
        $normalized = is_string($normalized) ? $normalized : null;

        return [
            'normalized_key' => $normalized,
            'normalized' => $normalized,
            'product_id' => $row['product_id'] ?? null,
            'product_slug' => $row['product_slug'] ?? null,
            'name' => (string) ($row['name'] ?? ''),
            'image' => $row['image'] ?? asset('images/placeholders/game-cover.svg'),
            'has_digital' => (bool) ($row['has_digital'] ?? false),
            'has_physical' => (bool) ($row['has_physical'] ?? false),
            'platforms' => is_array($row['platforms'] ?? null) ? $row['platforms'] : [],
            'currencies' => $currencies,
            'digital' => $digital,
            'physical' => $physical,
            'best_digital' => is_array($digital) ? ($digital['best'] ?? null) : null,
            'best_physical' => $row['best_physical'] ?? null,
            'updated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentCrossReferenceEntry(CrossReferenceEntry $entry): array
    {
        $digital = $entry->digital_payload ?? [];

        if (is_array($digital)) {
            $digital['currencies'] = array_values($digital['currencies'] ?? []);
        } else {
            $digital = [];
        }

        $physical = $entry->physical_payload ?? [];

        return [
            'normalized_key' => $entry->normalized_key,
            'normalized' => $entry->normalized_key,
            'name' => $entry->name,
            'image' => $entry->image_url,
            'has_digital' => (bool) $entry->has_digital,
            'has_physical' => (bool) $entry->has_physical,
            'platforms' => $entry->platforms ?? [],
            'currencies' => $entry->currencies ?? [],
            'digital' => $digital,
            'physical' => is_array($physical) ? $physical : [],
            'best_digital' => $entry->best_digital,
            'best_physical' => $entry->best_physical,
            'updated_at' => optional($entry->updated_at)->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $matches
     * @return string[]
     */
    protected function extractPlatformFilters(array $matches): array
    {
        return collect($matches)
            ->flatMap(fn (array $match) => $this->normalizeStringList($match['platforms'] ?? []))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $matches
     * @return string[]
     */
    protected function extractCurrencyFilters(array $matches): array
    {
        $codes = [];

        foreach ($matches as $match) {
            foreach (Arr::wrap($match['currencies'] ?? []) as $currency) {
                if (is_string($currency) && trim($currency) !== '') {
                    $codes[] = $currency;
                }
            }

            $digitalCurrencies = data_get($match, 'digital.currencies', []);

            foreach (Arr::wrap($digitalCurrencies) as $currency) {
                if (is_array($currency)) {
                    $code = $currency['code'] ?? null;
                    if (is_string($code) && trim($code) !== '') {
                        $codes[] = $code;
                    }

                    continue;
                }

                if (is_string($currency) && trim($currency) !== '') {
                    $codes[] = $currency;
                }
            }

            // Price guide rows are currently USD-based; ensure filter parity even when stored payloads omit USD.
            if ((bool) ($match['has_physical'] ?? false)) {
                $codes[] = 'USD';
            }
        }

        return collect($codes)
            ->map(static fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return string[]
     */
    protected function normalizeStringList(mixed $value): array
    {
        $values = [];

        foreach (Arr::wrap($value) as $key => $item) {
            if (is_string($key) && ! is_int($key)) {
                $values[] = (string) $key;
            }

            if (is_scalar($item)) {
                $values[] = (string) $item;
            } elseif (is_array($item)) {
                $values = array_merge($values, $this->normalizeStringList($item));
            }
        }

        return collect($values)
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();
    }

    protected function normalizeFrontendLimit(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value) && strtolower(trim($value)) === 'all') {
            return null;
        }

        $intValue = (int) $value;

        return $intValue > 0 ? $intValue : null;
    }
}
