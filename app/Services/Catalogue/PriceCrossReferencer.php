<?php

declare(strict_types=1);

namespace App\Services\Catalogue;

use App\Services\Catalogue\Concerns\HandlesCatalogueIndexes;
use App\Services\Catalogue\Concerns\HandlesNexardaSync;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\VideoGame;
use App\Models\VideoGamePrice;
use App\Models\VideoGameTitle;
use App\Models\VideoGameTitleSource;
use App\Support\Platforms\PlatformFamilyDetector;
use App\Support\Strings\GameNameNormalizer;
use Generator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class PriceCrossReferencer
{
    use HandlesCatalogueIndexes;
    use HandlesNexardaSync;

    private const CACHE_VERSION = 'v3';

    protected $casts = [
        'has_digital' => 'boolean',
        'has_physical' => 'boolean',
    ];

    public function __construct(
        private readonly ?string $giantBombFile = null,
        private readonly ?string $nexardaFile = null,
        private readonly ?string $priceGuideFile = null,
        private readonly ?int $cacheMinutes = null,
    ) {}

    public function build(): Collection
    {
        $ttl = now()->addMinutes(max(1, $this->cacheMinutes ?? (int) config('catalogue.cross_reference.cache_minutes', 45)));

        if ($this->shouldBypassPersistentCache()) {
            return collect(iterator_to_array($this->stream(), preserve_keys: false));
        }

        $cacheKey = $this->cacheKey();

        return Cache::remember($cacheKey, $ttl, function (): Collection {
            return collect(iterator_to_array($this->stream(), preserve_keys: false));
        });
    }

    public function stream(): Generator
    {
        [$keys, $giantBomb, $nexarda, $priceGuide, $mirror] = $this->prepareIndexes();

        foreach ($keys as $key) {
            $entry = $this->prepareEntry((string) $key, $giantBomb, $nexarda, $priceGuide, $mirror);

            if ($entry !== null) {
                yield $entry;
            }
        }
    }

    private function shouldBypassPersistentCache(): bool
    {
        if (config('catalogue.cross_reference.runtime_only', false)) {
            return true;
        }

        return Cache::getDefaultDriver() === 'file';
    }

    private function prepareIndexes(): array
    {
        // $giantBomb = $this->parseGiantBomb();
        $giantBomb = collect(); // Disabled for performance per user request
        $nexarda = $this->indexNexarda();
        $priceGuide = $this->indexPriceGuide();
        $mirror = $this->indexTheGamesDb();

        // Merge DB-backed Nexarda data if available
        $nexardaDb = $this->loadNexardaFromDatabase();
        if ($nexardaDb->isNotEmpty()) {
            $nexarda = $nexarda->merge($nexardaDb);
        }

        if ($giantBomb->isEmpty() && $nexarda->isEmpty() && $priceGuide->isEmpty() && $mirror->isEmpty()) {
            return [collect(), collect(), collect(), collect(), collect()];
        }

        $keys = collect()
            ->merge($giantBomb->keys())
            ->merge($nexarda->keys())
            ->merge($priceGuide->keys())
            ->merge($mirror->keys())
            ->unique()
            ->values();

        return [$keys, $giantBomb, $nexarda, $priceGuide, $mirror];
    }

    private function prepareEntry(string $key, Collection $giantBomb, Collection $nexarda, Collection $priceGuide, Collection $mirror): ?array
    {
        $game = $giantBomb->get($key);
        $digital = $nexarda->get($key);
        $mirrorEntry = $mirror->get($key);

        if (is_array($digital)) {
            $currencies = collect($digital['currencies'] ?? [])
                ->filter(fn (array $row) => array_key_exists('amount', $row))
                ->values();

            if ($currencies->isEmpty()) {
                $digital = null;
            } else {
                $digital['currencies'] = $currencies->all();
                $digital['best'] = $currencies
                    ->filter(fn (array $row) => $row['amount'] !== null)
                    ->sortBy('amount')
                    ->first();
            }
        } else {
            $digital = null;
        }

        $rawPhysical = $priceGuide->get($key, []);
        $physicalAll = collect(is_array($rawPhysical) ? $rawPhysical : [])
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row) {
                // Some downstream consumers (and a few historical mirrors) provide only a formatted value.
                // Ensure we always have a numeric `price` available for comparisons and sorting.
                if (! array_key_exists('price', $row) && isset($row['formatted_price'])) {
                    $row['price'] = $this->normalizeNumber($row['formatted_price']);
                }

                if (! isset($row['formatted_price']) && ($row['price'] ?? null) !== null) {
                    $row['formatted_price'] = $this->formatUsd((float) $row['price'], null);
                }

                return $row;
            })
            ->values();

        $bestPhysical = $physicalAll
            ->filter(fn (array $row) => $row['price'] !== null)
            ->sortBy('price')
            ->first();

        $physical = $physicalAll
            ->sortBy(function (array $row) {
                return $row['price'] ?? INF;
            })
            ->take(6)
            ->values();

        if (! $game && ! $digital && $physical->isEmpty() && ! $mirrorEntry) {
            return null;
        }

        $name = $game['name']
            ?? ($mirrorEntry['name'] ?? null)
            ?? ($digital['name'] ?? null)
            ?? ($physical->first()['product_name'] ?? null)
            ?? (string) Str::of($key)->headline();

        $platforms = collect()
            ->merge($game['platforms'] ?? [])
            ->merge($digital['platforms'] ?? [])
            ->merge($mirrorEntry ? array_filter([$mirrorEntry['platform'] ?? null]) : [])
            ->merge($physical->pluck('console')->filter()->all())
            ->filter()
            ->map(fn ($value) => is_string($value) ? $value : null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $image = $game['image'] ?? ($mirrorEntry['image'] ?? null);
        $image = is_string($image) ? trim($image) : null;

        if ($image === null || $image === '') {
            $image = $this->resolveFallbackImageFromDatabase(
                normalized: $key,
                name: $name,
                platforms: $platforms
            );

            // Only fall back to a placeholder when *all* DB-backed sources fail.
            if ($image === null || $image === '') {
                $image = $this->placeholderImageUrl();
            }
        }

        return [
            'guid' => $game['guid']
                ?? ($mirrorEntry && isset($mirrorEntry['id']) ? 'mirror-'.$mirrorEntry['id'] : null),
            'name' => $name,
            'image' => $image,
            'normalized' => $key,
            'digital' => $digital,
            'physical' => $physical->all(),
            'best_physical' => $bestPhysical,
            'platforms' => $platforms,
            'has_digital' => $digital !== null,
            'has_physical' => $physical->isNotEmpty(),
        ];
    }

    /**
     * When cross-reference entries lack a primary image (common for price-guide-only matches),
     * attempt to resolve an image from already-ingested, DB-backed provider title rows.
     *
     * Order matters: prefer richer metadata sources first.
     */
    private function resolveFallbackImageFromDatabase(string $normalized, ?string $name, array $platforms): ?string
    {
        return null; // Disabled for performance - causing timeouts on build()
        // Avoid expensive lookups when the schema isn't present (e.g., partial test schema).
        if (! Schema::hasTable('video_game_titles') || ! Schema::hasTable('video_game_sources')) {
            return null;
        }

        $candidates = [$normalized];

        $normalizedFromName = $this->normalizeName($name);
        if (is_string($normalizedFromName) && $normalizedFromName !== '') {
            $candidates[] = $normalizedFromName;
        }

        $candidates = array_values(array_unique(array_filter($candidates, fn ($v) => is_string($v) && $v !== '')));

        if ($candidates === []) {
            return null;
        }

        $providerPriority = $this->providerKeysForImageLookup($platforms);

        $select = [
            'vgs.provider_key as provider_key',
            'vgt.links as links',
            'vgt.media as media',
            'vgt.payload as payload',
        ];

        // Optional columns vary across historical migrations.
        foreach (['provider_item_id', 'title', 'raw_title'] as $column) {
            if (Schema::hasColumn('video_game_titles', $column)) {
                $select[] = "vgt.{$column} as {$column}";
            }
        }

        try {
            $rows = DB::table('video_game_titles as vgt')
                ->join('video_game_sources as vgs', 'vgs.id', '=', 'vgt.video_game_source_id')
                ->whereIn('vgt.normalized_title', $candidates)
                ->select($select)
                ->get();
        } catch (Throwable) {
            return null;
        }

        if ($rows->isEmpty()) {
            return null;
        }

        $byProvider = [];

        foreach ($rows as $row) {
            $providerKey = is_string($row->provider_key ?? null) ? $row->provider_key : null;
            if (! $providerKey) {
                continue;
            }

            $byProvider[$providerKey][] = $row;
        }

        foreach ($providerPriority as $providerKey) {
            foreach (($byProvider[$providerKey] ?? []) as $row) {
                $links = $this->decodeJson($row->links ?? null);
                $media = $this->decodeJson($row->media ?? null);
                $payload = $this->decodeJson($row->payload ?? null);

                $image = $this->resolveCanonicalImage($links, $media, $payload);

                if (is_string($image) && trim($image) !== '') {
                    return trim($image);
                }
            }
        }

        return null;
    }

    /**
     * Preferred provider order for image lookups.
     *
     * Platform-aware: only query store sources if the title appears to belong to that family.
     * This keeps the logic deterministic and avoids unnecessary/incorrect store biases.
     *
     * @return array<int, string>
     */
    private function providerKeysForImageLookup(array $platforms): array
    {
        $providerKeys = [
            // Resource-rich metadata sources
            'rawg',
            'igdb',
            'thegamesdb',
            'giantbomb',
        ];

        if ($this->looksLikePlayStationFamily($platforms)) {
            $providerKeys[] = 'playstation_store';
        }

        if ($this->looksLikeXboxFamily($platforms)) {
            // In this repo we model “Xbox store” under Microsoft Store.
            $providerKeys[] = 'microsoft_store';
        }

        return $providerKeys;
    }

    private function looksLikePlayStationFamily(array $platforms): bool
    {
        return PlatformFamilyDetector::looksLikePlayStationFamily($platforms);
    }

    private function looksLikeXboxFamily(array $platforms): bool
    {
        return PlatformFamilyDetector::looksLikeXboxFamily($platforms);
    }

    private function placeholderImageUrl(): string
    {
        // Placeholder should be used only as a last resort.
        // Keep consistent with the compare UI placeholder.
        return asset('images/placeholders/game-cover.svg');
    }

    private function cacheKey(): string
    {
        return 'catalogue:crossref:'.self::CACHE_VERSION.':giantbomb-nexarda-priceguide';
    }

    private function normalizeName(?string $name): ?string
    {
        return GameNameNormalizer::normalize($name);
    }

    private function resolveImage(array $row): ?string
    {
        $image = $row['image'] ?? null;
        if (is_array($image)) {
            foreach (['super_url', 'original_url', 'small_url'] as $key) {
                if (! empty($image[$key]) && is_string($image[$key])) {
                    return $image[$key];
                }
            }
        }

        $gallery = $row['images'] ?? null;
        if (is_array($gallery)) {
            foreach ($gallery as $candidate) {
                if (! is_array($candidate)) {
                    continue;
                }

                foreach (['super_url', 'original_url', 'small_url'] as $key) {
                    if (! empty($candidate[$key]) && is_string($candidate[$key])) {
                        return $candidate[$key];
                    }
                }
            }
        }

        return null;
    }

    private function normalizeNumber(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === 'unavailable') {
            return null;
        }

        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }

            $value = preg_replace('/[^0-9.\-]/', '', $value);
        }

        if ($value === '' || $value === null) {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function associateRow(?array $headers, array $row): ?array
    {
        if (! is_array($headers)) {
            return null;
        }

        $headerCount = count($headers);
        if (count($row) < $headerCount) {
            $row = array_pad($row, $headerCount, null);
        }

        $assoc = [];
        foreach ($headers as $index => $column) {
            if (! is_string($column) || $column === '') {
                continue;
            }

            $assoc[$column] = $row[$index] ?? null;
        }

        return $assoc;
    }

    private function formatCurrency(float $amount, string $currency): string
    {
        $formatted = number_format($amount, 2, '.', ',');

        return match ($currency) {
            'USD' => '$'.$formatted,
            'EUR' => '€'.$formatted,
            'GBP' => '£'.$formatted,
            'AUD' => 'A$'.$formatted,
            'CAD' => 'C$'.$formatted,
            default => $currency.' '.$formatted,
        };
    }

    private function formatUsd(?float $amount, mixed $raw): ?string
    {
        if ($amount === null) {
            if (is_string($raw) && trim($raw) !== '') {
                return trim($raw);
            }

            return null;
        }

        $formatted = number_format($amount, 2, '.', ',');

        return '$'.$formatted;
    }

    private function extractPlatforms(array $row): array
    {
        $platforms = $row['platforms'] ?? null;

        if (! is_array($platforms)) {
            return [];
        }

        return collect($platforms)
            ->map(function ($platform) {
                if (is_array($platform)) {
                    return $platform['name'] ?? ($platform['abbreviation'] ?? null);
                }

                return is_string($platform) ? $platform : null;
            })
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->unique()
            ->values()
            ->all();
    }

}
