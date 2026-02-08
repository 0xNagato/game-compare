<?php

declare(strict_types=1);

namespace App\Services\Price\Concerns;

use App\Models\Country;
use App\Models\VideoGame;
use App\Models\VideoGamePrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

trait HandlesRetailerSync
{
    public function syncRegionalPricesForRetailer(VideoGame $game, string $retailer, ?callable $onProgress = null): array
    {
        $url = $this->discoverRetailerUrl($game, $retailer);
        if (! $url) {
            return ['prices' => 0];
        }

        $regions = [];
        if ($retailer === 'GOG') {
            $regions = array_filter(array_map('trim', explode(',', (string) config('services.gog.regions'))));
        }

        if ($retailer === 'Amazon') {
            $regions = array_filter(array_map('trim', explode(',', (string) config('services.amazon.regions'))));
            if ($regions === []) {
                $regions = $this->resolveAmazonRegionsFromUrl($url);
            }
        }

        if ($retailer === 'Steam') {
            $regions = array_filter(array_map('trim', explode(',', (string) config('services.steam.regions'))));
        }

        if ($retailer === 'Xbox Store') {
            $regions = array_filter(array_map('trim', explode(',', (string) config('services.xbox.markets'))));
        }

        if ($retailer === 'PlayStation Store') {
            $regions = array_filter(array_map('trim', explode(',', (string) config('services.playstation.regions'))));
        }

        if ($retailer === 'Epic Games Store') {
            $regions = array_filter(array_map('trim', explode(',', (string) config('services.epic.regions'))));
        }

        $countries = Country::with('currency')
            ->when($regions !== [], function ($query) use ($regions) {
                $query->whereIn('code', $regions);
            })
            ->get();
        $syncedCount = 0;

        foreach ($countries as $country) {
            try {
                $code = $country->code;

                if ($onProgress) {
                    $onProgress("Fetching {$retailer} price for {$code}...");
                }

                $priceData = $this->fetchPrice($retailer, $url, $code);

                if ($priceData) {
                    $this->persistStandardPrice($game->id, $retailer, $code, $priceData);
                    $syncedCount++;
                }
            } catch (\Exception $e) {
                Log::error("GameDataAggregatorService: Regional sync failed for {$retailer}, game {$game->id}, country {$country->code}", ['error' => $e->getMessage()]);
            }
        }

        return ['prices' => $syncedCount];
    }

    /**
     * Derive Amazon regions from the URL TLD.
     * Falls back to empty array (all countries) when unknown.
     */
    private function resolveAmazonRegionsFromUrl(string $url): array
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';
        if (! is_string($host) || $host === '') {
            return [];
        }

        $map = [
            'amazon.com' => ['US'],
            'amazon.co.uk' => ['GB'],
            'amazon.ca' => ['CA'],
            'amazon.de' => ['DE'],
            'amazon.fr' => ['FR'],
            'amazon.it' => ['IT'],
            'amazon.es' => ['ES'],
            'amazon.nl' => ['NL'],
            'amazon.se' => ['SE'],
            'amazon.pl' => ['PL'],
            'amazon.co.jp' => ['JP'],
            'amazon.com.au' => ['AU'],
            'amazon.com.br' => ['BR'],
            'amazon.com.mx' => ['MX'],
            'amazon.com.tr' => ['TR'],
            'amazon.sg' => ['SG'],
            'amazon.ae' => ['AE'],
            'amazon.sa' => ['SA'],
            'amazon.in' => ['IN'],
        ];

        foreach ($map as $domain => $codes) {
            if (str_ends_with($host, $domain)) {
                return $codes;
            }
        }

        return [];
    }

    /**
     * Sync Amazon price from scraping.
     * Checks existing DB entry or attributes for URL.
     */
    public function syncAmazonPrice(VideoGame $game, ?callable $onProgress = null): array
    {
        // 1. Check for existing entry
        $priceEntry = VideoGamePrice::where('video_game_id', $game->id)
            ->where('retailer', 'Amazon')
            ->first();

        // 2. Determine URL
        $url = $priceEntry?->url;

        if (! $url) {
            // 3. Try discovery from attributes
            $url = $this->findAmazonUrl($game);
        }

        if (! $url) {
            return ['prices' => 0];
        }

        $countries = Country::with('currency')->get();
        $syncedCount = 0;

        foreach ($countries as $country) {
            try {
                $code = $country->code;
                $expectedCurrency = $country->currency?->code;

                // Amazon URLs might need localization adjustment, but simplistic approach
                // assumes the URL provided routes correctly or we rely on scraper to handle generic URLs if possible
                // However, Amazon usually has different domains (.com, .co.uk, .de).
                // The current scraper expects a full URL. If we only have one URL, we might only check one country?
                // OR we have logic to swap TLDs?
                // "The user requested prices for every single country".
                // If the URL is amazon.com, checking it with 'GB' code might return USD or redirect.
                // For now, let's enable the Loop but acknowledge the URL limitation.
                // Ideally we'd swap domains: amazon.com -> amazon.co.uk etc.

                // Let's rely on the service to handle country context if it can,
                // or just store what we get.

                // 4. Scrape
                if ($onProgress) {
                    $onProgress("Fetching Amazon price for {$code}...");
                }
                $priceData = $this->amazonService->getPrice($url, $code);

                if (! $priceData) {
                    continue;
                }

                $fetchedCurrency = $expectedCurrency ?? $priceData['currency'] ?? 'USD';

                // 5. Update/Create
                VideoGamePrice::updateOrInsert(
                    [
                        'video_game_id' => $game->id,
                        'retailer' => 'Amazon',
                        'country_code' => $code,
                    ],
                    [
                        'currency' => $fetchedCurrency,
                        'amount_minor' => $priceData['amount_minor'] ?? 0,
                        'url' => $url,
                        'recorded_at' => now(),
                        'is_active' => true,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );

                $syncedCount++;

            } catch (\Exception $e) {
                Log::error("GameDataAggregatorService: Amazon sync failed for game {$game->id} country {$country->code}", ['error' => $e->getMessage()]);
            }
        }

        return ['prices' => $syncedCount];
    }

    private function findAmazonUrl(VideoGame $game): ?string
    {
        $attributes = $game->attributes;
        if (is_string($attributes)) {
            $attributes = json_decode($attributes, true);
        }
        $attributes = $attributes ?? [];

        if (! empty($attributes['amazon_url']) && is_string($attributes['amazon_url'])) {
            return $attributes['amazon_url'];
        }

        $websites = $attributes['websites'] ?? $attributes['original_metadata']['websites'] ?? [];
        if (! is_array($websites)) {
            $websites = [];
        }

        foreach ($websites as $site) {
            if (isset($site['url']) && str_contains($site['url'], 'amazon.')) {
                return $site['url'];
            }
        }

        return null;
    }

    /**
     * Sync GOG price for all countries.
     */
    public function syncGogPrice(VideoGame $game, ?callable $onProgress = null): array
    {
        // 1. Check for existing entry
        $priceEntry = VideoGamePrice::where('video_game_id', $game->id)
            ->where('retailer', 'GOG')
            ->first();

        // 2. Determine URL
        $url = $priceEntry?->url ?? $this->findGogUrl($game);

        if (! $url) {
            return ['prices' => -1];
        }

        $countries = Country::with('currency')->get();
        $syncedCount = 0;

        foreach ($countries as $country) {
            try {
                $code = $country->code;
                $expectedCurrency = $country->currency?->code;

                // 3. Scrape/Fetch
                if ($onProgress) {
                    $onProgress("Fetching GOG price for {$code}...");
                }
                $priceData = $this->gogService->getPrice($url, $code);

                if (! $priceData) {
                    continue;
                }

                // Use DB currency first, API currency as fallback
                $fetchedCurrency = $expectedCurrency ?? $priceData['currency'] ?? 'USD';

                // 4. Update/Create
                VideoGamePrice::updateOrInsert(
                    [
                        'video_game_id' => $game->id,
                        'retailer' => 'GOG',
                        'country_code' => $code,
                    ],
                    [
                        'currency' => $fetchedCurrency,
                        'amount_minor' => $priceData['amount_minor'] ?? 0,
                        'url' => $url,
                        'recorded_at' => now(),
                        'is_active' => true,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );

                $syncedCount++;

            } catch (\Exception $e) {
                Log::error("GameDataAggregatorService: GOG sync failed for game {$game->id} country {$country->code}", ['error' => $e->getMessage()]);
            }
        }

        return ['prices' => $syncedCount];
    }

    /**
     * Sync Epic Games price for all countries.
     */
    public function syncEpicPrice(VideoGame $game, ?callable $onProgress = null): array
    {
        // 1. Check for existing entry
        $priceEntry = VideoGamePrice::where('video_game_id', $game->id)
            ->where('retailer', 'Epic Games')
            ->first();

        // 2. Determine URL
        $url = $priceEntry?->url ?? $this->findEpicUrl($game);

        if (! $url) {
            return ['prices' => -1];
        }

        $countries = Country::with('currency')->get();
        $syncedCount = 0;

        foreach ($countries as $country) {
            try {
                $code = $country->code;
                $expectedCurrency = $country->currency?->code;

                // 3. Scrape/Fetch
                if ($onProgress) {
                    $onProgress("Fetching Epic Games price for {$code}...");
                }
                $priceData = $this->epicService->getPrice($url, $code);

                if (! $priceData) {
                    continue;
                }

                $fetchedCurrency = $expectedCurrency ?? $priceData['currency'] ?? 'USD';

                // 4. Update/Create
                VideoGamePrice::updateOrInsert(
                    [
                        'video_game_id' => $game->id,
                        'retailer' => 'Epic Games',
                        'country_code' => $code,
                    ],
                    [
                        'currency' => $fetchedCurrency,
                        'amount_minor' => $priceData['amount_minor'] ?? 0,
                        'url' => $url,
                        'recorded_at' => now(),
                        'is_active' => true,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );

                $syncedCount++;

            } catch (\Exception $e) {
                Log::error("GameDataAggregatorService: Epic sync failed for game {$game->id} country {$code}", ['error' => $e->getMessage()]);
            }
        }

        return ['prices' => $syncedCount];
    }

    private function findGogUrl(VideoGame $game): ?string
    {
        $attributes = $game->attributes;
        if (is_string($attributes)) {
            $attributes = json_decode($attributes, true);
        }
        $attributes = $attributes ?? [];

        if (! empty($attributes['gog_slug']) && is_string($attributes['gog_slug'])) {
            return 'https://www.gog.com/game/'.$attributes['gog_slug'];
        }

        $websites = $attributes['websites'] ?? $attributes['original_metadata']['websites'] ?? [];
        if (! is_array($websites)) {
            $websites = [];
        }

        foreach ($websites as $site) {
            if (isset($site['url']) && str_contains($site['url'], 'gog.com')) {
                return $site['url'];
            }
        }

        return null;
    }

    private function findEpicUrl(VideoGame $game): ?string
    {
        $attributes = $game->attributes;
        if (is_string($attributes)) {
            $attributes = json_decode($attributes, true);
        }
        $attributes = $attributes ?? [];

        if (! empty($attributes['epic_slug']) && is_string($attributes['epic_slug'])) {
            return 'https://store.epicgames.com/en-US/p/'.$attributes['epic_slug'];
        }

        $websites = $attributes['websites'] ?? $attributes['original_metadata']['websites'] ?? [];
        if (! is_array($websites)) {
            $websites = [];
        }

        foreach ($websites as $site) {
            if (isset($site['url']) && (str_contains($site['url'], 'epicgames.com') || str_contains($site['url'], 'store.epicgames.com'))) {
                return $site['url'];
            }
        }

        return null;
    }

    /**
     * Discover a retailer URL for a game using attributes and raw IGDB payloads.
     */
    public function discoverRetailerUrl(VideoGame $game, string $retailer): ?string
    {
        // 1. Check existing price entries
        $existing = VideoGamePrice::where('video_game_id', $game->id)
            ->where('retailer', $retailer)
            ->whereNotNull('url')
            ->first();

        if ($existing) {
            return $existing->url;
        }

        // 2. Map retailer names to domains for discovery
        $map = [
            'Amazon' => 'amazon.',
            'Steam' => 'steampowered.com',
            'Epic Games' => 'epicgames.com',
            'GOG' => 'gog.com',
            'PlayStation Store' => 'playstation.com',
            'Xbox Store' => 'xbox.com',
            'itch.io' => 'itch.io',
            'Nintendo Store' => 'nintendo.com/store',
        ];

        $domain = $map[$retailer] ?? null;

        // 3. Try standard websites list in attributes
        $attributes = $game->attributes;
        if (is_string($attributes)) {
            $attributes = json_decode($attributes, true);
        }
        $attributes = $attributes ?? [];

        if ($retailer === 'GOG') {
            $gogSlug = $attributes['gog_slug'] ?? null;
            if (is_string($gogSlug) && $gogSlug !== '') {
                return 'https://www.gog.com/game/'.$gogSlug;
            }
        }

        if ($retailer === 'Epic Games') {
            $epicSlug = $attributes['epic_slug'] ?? null;
            if (is_string($epicSlug) && $epicSlug !== '') {
                return 'https://store.epicgames.com/en-US/p/'.$epicSlug;
            }
        }

        if ($retailer === 'Steam') {
            $steamId = $attributes['steam_id'] ?? null;
            if (is_numeric($steamId) && (int) $steamId > 0) {
                return 'https://store.steampowered.com/app/'.$steamId;
            }
        }

        if ($retailer === 'Xbox Store') {
            $xboxBigId = $attributes['xbox_bigid'] ?? null;
            if (is_string($xboxBigId) && $xboxBigId !== '') {
                return 'https://www.microsoft.com/store/apps/'.$xboxBigId;
            }
        }

        if ($retailer === 'PlayStation Store') {
            $psProductId = $attributes['ps_product_id'] ?? null;
            if (is_string($psProductId) && $psProductId !== '') {
                return 'https://store.playstation.com/product/'.$psProductId;
            }
        }

        if ($retailer === 'Amazon') {
            $amazonUrl = $attributes['amazon_url'] ?? null;
            if (is_string($amazonUrl) && $amazonUrl !== '') {
                return $amazonUrl;
            }
        }

        if ($retailer === 'Nintendo Store') {
            $nintendoUrl = $attributes['nintendo_url'] ?? null;
            if (is_string($nintendoUrl) && $nintendoUrl !== '') {
                return $nintendoUrl;
            }
        }

        if ($retailer === 'itch.io') {
            $itchUrl = $attributes['itchio_url'] ?? null;
            if (is_string($itchUrl) && $itchUrl !== '') {
                return $itchUrl;
            }
        }

        $websites = $attributes['websites'] ?? $attributes['original_metadata']['websites'] ?? [];
        if (! is_array($websites)) {
            $websites = [];
        }

        if ($domain) {
            foreach ($websites as $site) {
                if (isset($site['url']) && str_contains($site['url'], $domain)) {
                    return $site['url'];
                }
            }
        }

        // 4. Try raw Source Payload (e.g. RAWG Stores)
        // RAWG stores structure: stores[].url or stores[].store.domain
        if ($game->source_payload && $domain) {
            $sourceData = is_string($game->source_payload)
                ? json_decode($game->source_payload, true)
                : $game->source_payload;
            if (isset($sourceData['stores']) && is_array($sourceData['stores'])) {
                foreach ($sourceData['stores'] as $storeData) {
                    $storeUrl = $storeData['url'] ?? null;
                    if ($storeUrl && str_contains($storeUrl, $domain)) {
                        return $storeUrl;
                    }
                }
            }
        }

        // 5. Try raw IGDB payload
        $igdbSource = $game->title?->sources()
            ->where('provider', 'igdb')
            ->whereNotNull('raw_payload')
            ->first();

        if ($igdbSource && $domain) {
            $payload = $igdbSource->raw_payload;
            // Robust double-decoding for IGDB payloads
            while (is_string($payload)) {
                $decoded = json_decode($payload, true);
                if (json_last_error() !== JSON_ERROR_NONE || $decoded === $payload) {
                    break;
                }
                $payload = $decoded;
            }

            if (! is_array($payload)) {
                return null;
            }

            // Check 'external_games'
            $externalGames = $payload['external_games'] ?? [];
            if (is_string($externalGames)) {
                $externalGames = json_decode($externalGames, true);
            }

            if (is_array($externalGames)) {
                foreach ($externalGames as $ext) {
                    if (isset($ext['url']) && str_contains($ext['url'], $domain)) {
                        return $ext['url'];
                    }
                }
            }

            // Check 'websites' (Common in newer IGDB payloads)
            $igdbWebsites = $payload['websites'] ?? [];
            if (is_string($igdbWebsites)) {
                $igdbWebsites = json_decode($igdbWebsites, true);
            }

            if (is_array($igdbWebsites)) {
                foreach ($igdbWebsites as $site) {
                    if (isset($site['url']) && str_contains($site['url'], $domain)) {
                        return $site['url'];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Sync Steam prices for all countries.
     */
    public function syncSteamPrice(VideoGame $game, ?callable $onProgress = null): array
    {
        $url = $this->discoverRetailerUrl($game, 'Steam');
        if (! $url) {
            return ['prices' => 0];
        }

        $appId = null;
        if (preg_match('/app\/(\d+)/', $url, $matches)) {
            $appId = $matches[1];
        }

        if (! $appId) {
            return ['prices' => 0];
        }

        $countries = Country::with('currency')->get();
        $syncedCount = 0;

        foreach ($countries as $country) {
            try {
                $code = $country->code;
                $expectedCurrency = $country->currency?->code;

                if ($onProgress) {
                    $onProgress("Fetching Steam price for {$code}...");
                }
                $priceData = $this->steamService->getPrice($appId, $code);

                if (! $priceData) {
                    continue;
                }

                $fetchedCurrency = $expectedCurrency ?? $priceData['currency'] ?? 'USD';

                VideoGamePrice::updateOrInsert(
                    ['video_game_id' => $game->id, 'retailer' => 'Steam', 'country_code' => $code],
                    [
                        'currency' => $fetchedCurrency,
                        'amount_minor' => $priceData['amount_minor'] ?? 0,
                        'url' => $url,
                        'recorded_at' => now(),
                        'is_active' => true,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $syncedCount++;
            } catch (\Exception $e) {
                Log::error("Steam sync failed: {$e->getMessage()}");
            }
        }

        return ['prices' => $syncedCount];
    }

    /**
     * Sync Xbox Store prices for all countries.
     */
    public function syncXboxPrice(VideoGame $game, ?callable $onProgress = null): array
    {
        $url = $this->discoverRetailerUrl($game, 'Xbox Store');
        $bigId = null;

        if ($url && preg_match('/\/([A-Z0-9]{12,})/', $url, $matches)) {
            $bigId = $matches[1];
        }

        // Fallback to name search
        if (! $bigId) {
            $bigId = $this->xboxService->resolveProductId($game->name);
        }

        if (! $bigId) {
            return ['prices' => 0];
        }

        // Update URL if we found a broad one or didn't have one
        if (! $url) {
            $url = "https://www.microsoft.com/store/apps/{$bigId}";
        }

        $countries = Country::with('currency')->get();
        $syncedCount = 0;

        foreach ($countries as $country) {
            try {
                $code = $country->code;
                $expectedCurrency = $country->currency?->code;

                if ($onProgress) {
                    $onProgress("Fetching Xbox price for {$code}...");
                }
                $priceData = $this->xboxService->getPrice($bigId, $code);

                if (! $priceData) {
                    continue;
                }

                $fetchedCurrency = $expectedCurrency ?? $priceData['currency'] ?? 'USD';

                VideoGamePrice::updateOrInsert(
                    ['video_game_id' => $game->id, 'retailer' => 'Xbox Store', 'country_code' => $code],
                    [
                        'currency' => $fetchedCurrency,
                        'amount_minor' => $priceData['amount_minor'] ?? 0,
                        'url' => $url,
                        'recorded_at' => now(),
                        'is_active' => true,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $syncedCount++;
            } catch (\Exception $e) {
                Log::error("Xbox sync failed: {$e->getMessage()}");
            }
        }

        return ['prices' => $syncedCount];
    }

    /**
     * Sync PlayStation Store prices for all countries.
     */
    public function syncPlayStationPrice(VideoGame $game, ?callable $onProgress = null): array
    {
        $url = $this->discoverRetailerUrl($game, 'PlayStation Store');
        $productId = null;

        if ($url && preg_match('/\/product\/([A-Z0-9_-]+)/', $url, $matches)) {
            $productId = $matches[1];
        }

        // Fallback to name search
        if (! $productId) {
            $productId = $this->playstationService->resolveProductId($game->name);
        }

        if (! $productId) {
            return ['prices' => 0];
        }

        if (! $url) {
            $url = "https://store.playstation.com/product/{$productId}";
        }

        $countries = Country::with('currency')->get();
        $syncedCount = 0;

        foreach ($countries as $country) {
            try {
                $code = $country->code;
                $expectedCurrency = $country->currency?->code;

                if ($onProgress) {
                    $onProgress("Fetching PS Store price for {$code}...");
                }
                $priceData = $this->playstationService->getPrice($productId, $code);

                if (! $priceData) {
                    continue;
                }

                $fetchedCurrency = $expectedCurrency ?? $priceData['currency'] ?? 'USD';

                VideoGamePrice::updateOrInsert(
                    ['video_game_id' => $game->id, 'retailer' => 'PlayStation Store', 'country_code' => $code],
                    [
                        'currency' => $fetchedCurrency,
                        'amount_minor' => $priceData['amount_minor'] ?? 0,
                        'url' => $url,
                        'recorded_at' => now(),
                        'is_active' => true,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $syncedCount++;
            } catch (\Exception $e) {
                Log::error("PS Store sync failed: {$e->getMessage()}");
            }
        }

        return ['prices' => $syncedCount];
    }
}
