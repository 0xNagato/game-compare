<?php

namespace App\Services\Price;

use App\Services\Price\Concerns\HandlesRetailerSync;
use App\Models\Country;
use App\Models\VideoGame;
use App\Models\VideoGamePrice;
use App\Services\Price\Amazon\AmazonScraperService;
use App\Services\Price\EpicGames\EpicGamesStoreService;
use App\Services\Price\Gog\GogStoreService;
use App\Services\Price\ItchIo\ItchIoScraperService;
use App\Services\Price\Steam\SteamStoreService;
use App\Services\Price\Xbox\XboxStoreService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GameDataAggregatorService
{
    use HandlesRetailerSync;

    public function __construct(
        private SteamStoreService $steamService,
        private AmazonScraperService $amazonService,
        private EpicGamesStoreService $epicService,
        private GogStoreService $gogService,
        private XboxStoreService $xboxService,
        private \App\Services\Price\PlayStation\PlayStationStoreService $playstationService,
        private ItchIoScraperService $itchIoService,
        private \App\Services\CurrencyCountryService $currencyService
    ) {}

    /**
     * Fetch all available prices AND media for a video game from all retailers and APIs.
     *
     * @param  bool  $forceRefresh  Force fetch even if recently updated
     * @param  bool  $includeMedia  Whether to fetch media (screenshots, videos, etc.)
     * @return array Array of price and media data grouped by retailer
     */
    public function getAllData(int $videoGameId, bool $forceRefresh = false, bool $includeMedia = true): array
    {
        $game = VideoGame::find($videoGameId);
        if (! $game) {
            return ['error' => 'Game not found'];
        }

        $query = VideoGamePrice::where('video_game_id', $videoGameId)
            ->where('is_active', true);

        if ($forceRefresh) {
            // Get all active price entries
            $priceEntries = $query->get();
        } else {
            // Only fetch if unknown (-1) or stale (>24h old)
            $priceEntries = $query->where(function ($q) {
                $q->where('amount_minor', -1)
                    ->orWhere('updated_at', '<', now()->subHours(24));
            })->get();
        }

        $results = [
            'game_id' => $videoGameId,
            'game_name' => $game->name,
            'fetched_at' => now()->toIso8601String(),
            'prices' => [],
            'media' => [],
            'metadata' => [],
            'errors' => [],
        ];

        // Track which retailers we've already fetched full details from (to avoid duplicate API calls)
        $fetchedRetailers = [];

        foreach ($priceEntries as $entry) {
            $retailer = $entry->retailer;
            $countryCode = $entry->country_code ?? 'US';
            $url = $entry->url ?? $this->discoverRetailerUrl($game, $retailer);

            if (! $url) {
                continue;
            }

            try {
                // For retailers with rich APIs (Steam, Xbox), fetch full details including media
                if ($includeMedia && ! in_array($retailer, $fetchedRetailers)) {
                    $fullData = $this->fetchFullDetails($retailer, $url, $countryCode);

                    if ($fullData) {
                        // Store price
                        if (isset($fullData['price'])) {
                            $this->updatePrice($entry, $fullData['price']);
                            $results['prices'][] = [
                                'retailer' => $retailer,
                                'country' => $countryCode,
                                'currency' => $fullData['price']['currency'],
                                'amount_minor' => $fullData['price']['amount_minor'],
                                'amount_formatted' => $this->formatPrice($fullData['price']['amount_minor'], $fullData['price']['currency']),
                                'url' => $url,
                                'discount_percent' => $fullData['price']['discount_percent'] ?? 0,
                                'fetched_at' => now()->toIso8601String(),
                            ];
                        }

                        // Store media
                        if (isset($fullData['media'])) {
                            $results['media'][$retailer] = $fullData['media'];

                            // Persist media to database
                            $this->persistMedia($videoGameId, $retailer, $fullData['media']);
                        }

                        // Store metadata
                        if (isset($fullData['metadata'])) {
                            $results['metadata'][$retailer] = $fullData['metadata'];
                        }

                        $fetchedRetailers[] = $retailer;

                        continue;
                    }
                }

                // Fallback to price-only fetch
                $priceData = $this->fetchPrice($retailer, $url, $countryCode);

                if ($priceData) {
                    $this->updatePrice($entry, $priceData);

                    $results['prices'][] = [
                        'retailer' => $retailer,
                        'country' => $countryCode,
                        'currency' => $priceData['currency'],
                        'amount_minor' => $priceData['amount_minor'],
                        'amount_formatted' => $this->formatPrice($priceData['amount_minor'], $priceData['currency']),
                        'url' => $url,
                        'fetched_at' => now()->toIso8601String(),
                    ];
                } else {
                    $results['errors'][] = [
                        'retailer' => $retailer,
                        'country' => $countryCode,
                        'message' => 'Failed to fetch price',
                        'url' => $url,
                    ];
                }
            } catch (\Exception $e) {
                Log::error("GameDataAggregatorService: Error fetching {$retailer} data", [
                    'game_id' => $videoGameId,
                    'retailer' => $retailer,
                    'error' => $e->getMessage(),
                ]);

                $results['errors'][] = [
                    'retailer' => $retailer,
                    'country' => $countryCode,
                    'message' => $e->getMessage(),
                    'url' => $url,
                ];
            }
        }

        return $results;
    }

    /**
     * Fetch full details (price + media + metadata) from retailers that support it.
     */
    private function fetchFullDetails(string $retailer, string $url, string $countryCode): ?array
    {
        return match ($retailer) {
            'Steam' => $this->fetchSteamFullDetails($url, $countryCode),
            'Xbox Store' => $this->fetchXboxFullDetails($url, $countryCode),
            'PlayStation Store' => $this->fetchPlayStationFullDetails($url, $countryCode),
            'GOG' => $this->gogService->getFullDetails($url, $countryCode),
            'Epic Games' => $this->epicService->getFullDetails($url, $countryCode),
            'itch.io' => $this->fetchItchIoFullDetails($url),
            default => null,
        };
    }

    private function fetchItchIoFullDetails(string $url): ?array
    {
        // Extract slug and username from itch.io URL: https://username.itch.io/game-slug
        if (preg_match('/https?:\/\/([^\.]+)\.itch\.io\/([^\/]+)/', $url, $matches)) {
            $username = $matches[1];
            $gameSlug = $matches[2];

            return $this->itchIoService->getFullDetails($gameSlug, $username);
        }

        return null;
    }

    private function fetchSteamFullDetails(string $url, string $countryCode): ?array
    {
        // Extract Steam App ID from URL
        if (preg_match('/app\/(\d+)/', $url, $matches)) {
            $appId = $matches[1];

            return $this->steamService->getFullDetails($appId, $countryCode);
        }

        return null;
    }

    private function fetchXboxFullDetails(string $url, string $countryCode): ?array
    {
        // Extract BigId from URL
        if (preg_match('/\/([A-Z0-9]{12,})/', $url, $matches)) {
            $bigId = $matches[1];

            return $this->xboxService->getFullDetails($bigId, $countryCode);
        }

        return null;
    }

    private function fetchPlayStationFullDetails(string $url, string $countryCode): ?array
    {
        // Extract product ID from PlayStation URL
        // Formats: /en-us/product/UP0001-CUSA00744_00-GTAVDIGITALDOWNL
        if (preg_match('/\/product\/([A-Z0-9_-]+)/', $url, $matches)) {
            $productId = $matches[1];

            return $this->playstationService->getFullDetails($productId, $countryCode, 'en');
        }

        return null;
    }

    /**
     * Route to appropriate price fetching service based on retailer.
     */
    private function fetchPrice(string $retailer, string $url, string $countryCode): ?array
    {
        return match ($retailer) {
            'Steam' => $this->fetchSteamPrice($url, $countryCode),
            'Amazon' => $this->amazonService->getPrice($url, $countryCode),
            'Epic Games' => $this->epicService->getPrice($url, $countryCode),
            'GOG' => $this->gogService->getPrice($url, $countryCode),
            'Xbox Store' => $this->fetchXboxPrice($url, $countryCode),
            'PlayStation Store' => $this->fetchPlayStationPrice($url, $countryCode),
            'itch.io' => $this->fetchItchIoPrice($url),
            default => null,
        };
    }

    private function fetchItchIoPrice(string $url): ?array
    {
        if (preg_match('/https?:\/\/([^\.]+)\.itch\.io\/([^\/]+)/', $url, $matches)) {
            $username = $matches[1];
            $gameSlug = $matches[2];

            return $this->itchIoService->getPrice($gameSlug, $username);
        }

        return null;
    }

    private function fetchSteamPrice(string $url, string $countryCode): ?array
    {
        if (preg_match('/app\/(\d+)/', $url, $matches)) {
            $appId = $matches[1];

            return $this->steamService->getPrice($appId, $countryCode);
        }

        return null;
    }

    private function fetchXboxPrice(string $url, string $countryCode): ?array
    {
        if (preg_match('/\/([A-Z0-9]{12,})/', $url, $matches)) {
            $bigId = $matches[1];

            return $this->xboxService->getPrice($bigId, $countryCode);
        }

        return null;
    }

    private function fetchPlayStationPrice(string $url, string $countryCode): ?array
    {
        if (preg_match('/\/product\/([A-Z0-9_-]+)/', $url, $matches)) {
            $productId = $matches[1];

            return $this->playstationService->getPrice($productId, $countryCode);
        }

        return null;
    }

    /**
     * Update price entry in database.
     */
    private function updatePrice(VideoGamePrice $entry, array $priceData): void
    {
        $this->persistStandardPrice($entry->video_game_id, $entry->retailer, $entry->country_code ?? 'US', $priceData);
    }

    /**
     * Persist media to database (images and videos tables) with full column coverage.
     */
    public function persistMedia(int $videoGameId, string $source, array $media): void
    {
        try {
            // Standardize source name
            $source = strtolower($source);

            // 1. Store screenshots/images
            if (! empty($media['screenshots'] ?? $media['images'])) {
                $images = $media['screenshots'] ?? $media['images'];
                foreach ($images as $index => $image) {
                    $url = $image['url'] ?? $image['full'] ?? $image['thumbnail'] ?? null;
                    if (! $url) {
                        continue;
                    }

                    $this->persistStandardImage($videoGameId, $source, [
                        'url' => $url,
                        'type' => $image['type'] ?? 'screenshot',
                        'external_id' => $image['external_id'] ?? "{$source}-{$videoGameId}-img-{$index}",
                        'alt_text' => $image['alt_text'] ?? null,
                        'order' => $index,
                        'urls' => [
                            'original' => $url,
                            'thumbnail' => $image['thumbnail'] ?? null,
                        ],
                    ]);
                }
            }

            // 2. Store specific key images
            if (! empty($media['header_image'])) {
                $this->persistStandardImage($videoGameId, $source, [
                    'url' => $media['header_image'],
                    'type' => 'header',
                    'collection' => 'header',
                ]);
            }

            if (! empty($media['background'])) {
                $this->persistStandardImage($videoGameId, $source, [
                    'url' => $media['background'],
                    'type' => 'background',
                    'collection' => 'background',
                ]);
            }

            if (! empty($media['cover_image'])) {
                $this->persistStandardImage($videoGameId, $source, [
                    'url' => $media['cover_image'],
                    'type' => 'cover',
                    'collection' => 'cover',
                ]);
            }

            // 3. Store videos/trailers
            $videos = null;
            if (isset($media['movies']) && is_array($media['movies']) && $media['movies'] !== []) {
                $videos = $media['movies'];
            } elseif (isset($media['videos']) && is_array($media['videos']) && $media['videos'] !== []) {
                $videos = $media['videos'];
            }

            if ($videos !== null) {
                foreach ($videos as $index => $video) {
                    $videoUrl = $video['url'] ?? $video['webm_max'] ?? $video['mp4_max'] ?? $video['hls_max'] ?? null;
                    if (! $videoUrl) {
                        continue;
                    }

                    $this->persistStandardVideo($videoGameId, $source, [
                        'url' => $videoUrl,
                        'title' => $video['name'] ?? $video['title'] ?? null,
                        'thumbnail_url' => $video['thumbnail'] ?? $video['thumbnail_url'] ?? null,
                        'external_id' => $video['id'] ?? $video['external_id'] ?? "{$source}-{$videoGameId}-vid-{$index}",
                        'order' => $index,
                        'urls' => [
                            'mp4_max' => $video['mp4_max'] ?? ($source === 'steam' ? ($video['url'] ?? null) : null),
                            'webm_max' => $video['webm_max'] ?? null,
                        ],
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error('GameDataAggregatorService: Failed to persist media', [
                'game_id' => $videoGameId,
                'source' => $source,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Standardized Image Persistence (fills EVERY column).
     */
    public function persistStandardImage(int $gameId, string $provider, array $data): int
    {
        $url = $data['url'];
        $type = $data['type'] ?? 'default';
        $collectionName = $data['collection'] ?? $type;

        // Ensure a media record exists
        $mediaId = DB::table('media')->where('model_type', 'App\\Models\\VideoGame')
            ->where('model_id', $gameId)
            ->where('collection_name', $collectionName)
            ->where('name', 'like', "%{$provider}%")
            ->value('id');

        if (! $mediaId) {
            $mediaId = DB::table('media')->insertGetId([
                'model_type' => 'App\\Models\\VideoGame',
                'model_id' => $gameId,
                'uuid' => \Illuminate\Support\Str::uuid(),
                'collection_name' => $collectionName,
                'name' => "{$provider}-{$type}-".uniqid(),
                'file_name' => basename(parse_url($url, PHP_URL_PATH) ?: 'image.jpg'),
                'mime_type' => 'image/jpeg',
                'disk' => 'public',
                'conversions_disk' => 'public',
                'size' => 0,
                'manipulations' => json_encode([]),
                'custom_properties' => json_encode(['provider' => $provider, 'type' => $type]),
                'generated_conversions' => json_encode([]),
                'responsive_images' => json_encode([]),
                'order_column' => $data['order'] ?? 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('images')->updateOrInsert(
            ['imageable_type' => 'App\\Models\\VideoGame', 'imageable_id' => $gameId, 'url' => $url],
            [
                'video_game_id' => $gameId,
                'media_id' => $mediaId,
                'provider' => $provider,
                'external_id' => $data['external_id'] ?? null,
                'collection_names' => json_encode([$collectionName, $type]),
                'primary_collection' => $collectionName,
                'alt_text' => $data['alt_text'] ?? "Image for game ID {$gameId}",
                'urls' => json_encode($data['urls'] ?? ['original' => $url]),
                'metadata' => json_encode(array_merge(['source' => $provider, 'type' => $type], $data['metadata'] ?? [])),
                'order_column' => $data['order'] ?? 0,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return (int) $mediaId;
    }

    /**
     * Standardized Video Persistence (fills EVERY column).
     */
    public function persistStandardVideo(int $gameId, string $provider, array $data): int
    {
        $url = $data['url'];

        // Media record for video
        $mediaId = DB::table('media')->insertGetId([
            'model_type' => 'App\\Models\\VideoGame',
            'model_id' => $gameId,
            'uuid' => \Illuminate\Support\Str::uuid(),
            'collection_name' => 'trailers',
            'name' => $data['title'] ?? "{$provider}-video-".uniqid(),
            'file_name' => basename(parse_url($url, PHP_URL_PATH) ?: 'video.mp4'),
            'mime_type' => 'video/mp4',
            'disk' => 'public',
            'conversions_disk' => 'public',
            'size' => 0,
            'manipulations' => json_encode([]),
            'custom_properties' => json_encode(['provider' => $provider]),
            'generated_conversions' => json_encode([]),
            'responsive_images' => json_encode([]),
            'order_column' => $data['order'] ?? 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('videos')->updateOrInsert(
            ['videoable_type' => 'App\\Models\\VideoGame', 'videoable_id' => $gameId, 'url' => $url],
            [
                'video_game_id' => $gameId,
                'media_id' => $mediaId,
                'provider' => $provider,
                'video_id' => $data['external_id'] ?? null,
                'external_id' => $data['external_id'] ?? null,
                'collection_names' => json_encode(['trailers', 'gameplay']),
                'primary_collection' => 'trailers',
                'thumbnail_url' => $data['thumbnail_url'] ?? null,
                'title' => $data['title'] ?? 'Trailer',
                'urls' => json_encode($data['urls'] ?? ['original' => $url]),
                'order_column' => $data['order'] ?? 0,
                'metadata' => json_encode(array_merge(['source' => $provider], $data['metadata'] ?? [])),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return (int) $mediaId;
    }

    /**
     * Standardized Product/Price Persistence.
     */
    public function persistStandardPrice(int $gameId, string $retailer, string $countryCode, array $priceData): void
    {
        $currency = $this->currencyService->getCurrencyForCountry($countryCode);

        // 1. Manage Product Entry (Central table for all store items)
        $productId = $priceData['product_id'] ?? $priceData['sku'] ?? null;
        if ($productId) {
            $this->saveProduct($gameId, $retailer, $productId, $priceData);
        }

        // 2. Manage Price Entry
        DB::table('video_game_prices')->updateOrInsert(
            [
                'video_game_id' => $gameId,
                'retailer' => $retailer,
                'country_code' => $countryCode,
            ],
            [
                'product_id' => $productId,
                'currency' => $currency,
                'amount_minor' => $priceData['amount_minor'] ?? 0,
                'url' => $priceData['url'] ?? null,
                'recorded_at' => now(),
                'is_active' => true,
                'sku' => $priceData['sku'] ?? $productId,
                'condition' => $priceData['condition'] ?? 'new',
                'is_retail_buy' => true,
                'metadata' => json_encode(array_merge(['source' => strtolower($retailer)], $priceData['metadata'] ?? [])),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    /**
     * Save/Update Product details.
     */
    private function saveProduct(int $gameId, string $retailer, string $productId, array $data): void
    {
        $game = VideoGame::find($gameId);

        DB::table('products')->updateOrInsert(
            ['id' => $productId],
            [
                'type' => strtolower($retailer),
                'name' => $data['name'] ?? $game->name,
                'title' => $data['name'] ?? $game->name,
                'slug' => \Illuminate\Support\Str::slug(($data['name'] ?? $game->name).'-'.$retailer),
                'platform' => $data['platform'] ?? 'Unknown',
                'release_date' => $data['release_date'] ?? $game->release_date,
                'synopsis' => $data['synopsis'] ?? $game->summary,
                'rating' => $game->rating,
                'popularity_score' => $game->popularity_score,
                'metadata' => json_encode($data['metadata'] ?? []),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    /**
     * Format price for human-readable display using database currency info.
     */
    private function formatPrice(int $amountMinor, string $currency): string
    {
        return $this->currencyService->formatPrice($amountMinor, $currency);
    }

    /**
     * Get lowest price across all retailers for a game.
     */
    public function getLowestPrice(int $videoGameId, ?string $targetCurrency = 'USD'): ?array
    {
        $prices = VideoGamePrice::where('video_game_id', $videoGameId)
            ->where('is_active', true)
            ->where('amount_minor', '>', 0)
            ->where('currency', $targetCurrency)
            ->orderBy('amount_minor', 'asc')
            ->first();

        if (! $prices) {
            return null;
        }

        return [
            'retailer' => $prices->retailer,
            'country' => $prices->country_code,
            'currency' => $prices->currency,
            'amount_minor' => $prices->amount_minor,
            'amount_formatted' => $this->formatPrice($prices->amount_minor, $prices->currency),
            'url' => $prices->url,
        ];
    }

    /**
     * Get price comparison across all retailers.
     */
    public function comparePrices(int $videoGameId, ?string $targetCurrency = 'USD'): array
    {
        $prices = VideoGamePrice::where('video_game_id', $videoGameId)
            ->where('is_active', true)
            ->where('amount_minor', '>', 0)
            ->where('currency', $targetCurrency)
            ->orderBy('amount_minor', 'asc')
            ->get();

        return $prices->map(function ($price) {
            return [
                'retailer' => $price->retailer,
                'country' => $price->country_code,
                'currency' => $price->currency,
                'amount_minor' => $price->amount_minor,
                'amount_formatted' => $this->formatPrice($price->amount_minor, $price->currency),
                'url' => $price->url,
                'last_updated' => $price->updated_at->diffForHumans(),
            ];
        })->toArray();
    }

    /**
     * Sync prices for a retailer across ALL countries in the database.
     */
}
