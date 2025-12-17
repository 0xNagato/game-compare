<?php

namespace App\Services\PriceIngestion\Providers;

use App\Services\PriceIngestion\Exceptions\ProviderException;
use App\Services\PriceIngestion\Support\RequestHashLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PlayStationStoreProvider
{
    public function __construct(
        private readonly string $baseUrl = 'https://store.playstation.com/store/api/chihiro/00_09_000',
        private readonly int $timeout = 15,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     * @return array{
     *   results: array<int, array{
     *     game: array{title:string, slug:string, platform:string, category:string, metadata: array<string, mixed>},
     *     deals: array<int, array{
     *       deal_id:string, store_id:string, sale_price:float, normal_price:float, currency:string, region_code:string, last_change:int, extras: array<string, mixed>
     *     }>
     *   }>,
     *   meta: array<string, mixed>
     * }
     */
    public function fetchDeals(array $options = []): array
    {
        $catalog = $this->normalizeCatalog(Arr::get($options, 'catalog_queries', []));

        if ($catalog->isEmpty()) {
            return [
                'results' => [],
                'meta' => [
                    'provider' => 'playstation_store',
                    'provider_name' => 'PlayStation Store',
                    'generated_at' => now()->toIso8601String(),
                    'product_count' => 0,
                    'message' => 'No PlayStation Store catalog entries configured.',
                ],
            ];
        }

        $locales = $this->normalizeLocales(Arr::get($options, 'locales', []));

        if ($locales->isEmpty()) {
            return [
                'results' => [],
                'meta' => [
                    'provider' => 'playstation_store',
                    'provider_name' => 'PlayStation Store',
                    'generated_at' => now()->toIso8601String(),
                    'product_count' => $catalog->count(),
                    'message' => 'No PlayStation Store locale definitions configured.',
                ],
            ];
        }

        $dealsBySlug = [];

        foreach ($locales as $locale) {
            foreach ($catalog as $catalogEntry) {
                try {
                    $productData = $this->requestProductData($locale, $catalogEntry);

                    if (empty($productData)) {
                        continue;
                    }

                    $slug = $catalogEntry['product_slug'];

                    // Extract pricing information
                    $prices = $this->extractPricing($productData, $locale, $catalogEntry);

                    if (! empty($prices)) {
                        if (! isset($dealsBySlug[$slug])) {
                            $dealsBySlug[$slug] = [];
                        }
                        $dealsBySlug[$slug] = array_merge($dealsBySlug[$slug], $prices);
                    }
                } catch (\Throwable $e) {
                    // Log error but continue processing other entries
                    RequestHashLogger::logFailure(
                        'playstation_store',
                        $this->buildProductUrl($locale, $catalogEntry),
                        [],
                        null,
                        $e->getMessage()
                    );
                }
            }
        }

        $results = $catalog->map(function (array $record) use (&$dealsBySlug) {
            $deals = $dealsBySlug[$record['product_slug']] ?? [];

            if (empty($deals)) {
                return null;
            }

            return [
                'game' => [
                    'title' => $record['title'],
                    'slug' => $record['product_slug'],
                    'platform' => $record['platform'],
                    'category' => $record['category'],
                    'metadata' => array_filter([
                        'source' => 'playstation_store',
                        'product_id' => $record['product_id'] ?? null,
                        'regions' => array_values(array_unique(array_map(fn ($deal) => $deal['region_code'], $deals))),
                    ]),
                ],
                'deals' => $deals,
            ];
        })->filter()->values()->all();

        return [
            'results' => $results,
            'meta' => [
                'provider' => 'playstation_store',
                'provider_name' => 'PlayStation Store',
                'generated_at' => now()->toIso8601String(),
                'product_count' => $catalog->count(),
                'stub' => false,
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $catalog
     * @return Collection<int, array{product_id:string, product_slug:string, title:string, platform:string, category:string, search_query:string|null}>
     */
    protected function normalizeCatalog(array $catalog): Collection
    {
        /** @var Collection<int, array{product_id:string, product_slug:string, title:string, platform:string, category:string, search_query:string|null}> $out */
        $out = collect($catalog)
            ->map(function ($entry): ?array {
                if (! is_array($entry)) {
                    return null;
                }

                $productId = (string) ($entry['product_id'] ?? $entry['id'] ?? '');
                $slug = (string) ($entry['product_slug'] ?? $entry['slug'] ?? '');
                $searchQuery = (string) ($entry['search_query'] ?? $entry['search'] ?? '');

                // Either product_id or search_query is required
                if (($productId === '' && $searchQuery === '') || $slug === '') {
                    return null;
                }

                return [
                    'product_id' => $productId,
                    'product_slug' => $slug,
                    'title' => (string) ($entry['title'] ?? Str::headline(str_replace('-', ' ', $slug))),
                    'platform' => (string) ($entry['platform'] ?? 'PlayStation 5'),
                    'category' => (string) ($entry['category'] ?? 'Game'),
                    'search_query' => $searchQuery !== '' ? $searchQuery : null,
                ];
            })
            ->filter(fn ($row) => is_array($row))
            ->values();

        return $out;
    }

    /**
     * @param  array<int, mixed>  $locales
     * @return Collection<int, array{locale:string, region_code:string, currency:string, store_id:string, language:string, country:string}>
     */
    protected function normalizeLocales(array $locales): Collection
    {
        /** @var Collection<int, array{locale:string, region_code:string, currency:string, store_id:string, language:string, country:string}> $result */
        $result = collect($locales)
            ->map(function ($locale): ?array {
                if (is_string($locale)) {
                    $parts = explode('-', $locale);
                    $language = $parts[0] ?? 'en';
                    $country = Str::upper($parts[1] ?? 'US');
                } elseif (is_array($locale)) {
                    $language = (string) ($locale['language'] ?? 'en');
                    $country = Str::upper((string) ($locale['country'] ?? 'US'));
                    $locale = sprintf('%s-%s', $language, Str::lower($country));
                } else {
                    return null;
                }

                // Map country to currency (simplified mapping)
                $currencyMap = [
                    'US' => 'USD',
                    'CA' => 'CAD',
                    'MX' => 'MXN',
                    'BR' => 'BRL',
                    'AR' => 'ARS',
                    'CL' => 'CLP',
                    'PE' => 'PEN',
                    'GB' => 'GBP',
                    'IE' => 'EUR',
                    'DE' => 'EUR',
                    'FR' => 'EUR',
                    'ES' => 'EUR',
                    'IT' => 'EUR',
                    'PT' => 'EUR',
                    'NL' => 'EUR',
                    'BE' => 'EUR',
                    'SE' => 'SEK',
                    'NO' => 'NOK',
                    'DK' => 'DKK',
                    'FI' => 'EUR',
                    'PL' => 'PLN',
                    'CZ' => 'CZK',
                    'AE' => 'AED',
                    'SA' => 'SAR',
                    'IN' => 'INR',
                    'JP' => 'JPY',
                    'KR' => 'KRW',
                    'SG' => 'SGD',
                    'HK' => 'HKD',
                    'TW' => 'TWD',
                    'AU' => 'AUD',
                    'NZ' => 'NZD',
                ];

                $currency = $currencyMap[$country] ?? 'USD';

                return [
                    'locale' => $locale,
                    'region_code' => $country,
                    'currency' => $currency,
                    'store_id' => sprintf('playstation_store_%s', Str::lower($country)),
                    'language' => $language,
                    'country' => $country,
                ];
            })
            ->filter(fn ($locale) => is_array($locale))
            ->unique('locale')
            ->values();

        return $result;
    }

    /**
     * @param  array{locale:string, region_code:string, currency:string, store_id:string, language:string, country:string}  $locale
     * @param  array{product_id:string, product_slug:string, title:string, platform:string, category:string, search_query:string|null}  $catalogEntry
     * @return array<string, mixed>
     */
    protected function requestProductData(array $locale, array $catalogEntry): array
    {
        $url = $this->buildProductUrl($locale, $catalogEntry);
        $params = [];

        $response = Http::timeout($this->timeout)
            ->acceptJson()
            ->withHeaders([
                'Accept-Language' => $locale['locale'],
            ])
            ->get($url, $params);

        $statusCode = $response->status();
        $body = $response->body();

        if ($response->successful()) {
            RequestHashLogger::logSuccess(
                'playstation_store',
                $url,
                $params,
                $statusCode,
                $body
            );

            $payload = $response->json();

            if (! is_array($payload)) {
                throw new ProviderException('PlayStation Store response payload was invalid.');
            }

            return $payload;
        } else {
            RequestHashLogger::logFailure(
                'playstation_store',
                $url,
                $params,
                $statusCode,
                sprintf('HTTP %d: %s', $statusCode, $body)
            );

            throw new ProviderException(sprintf(
                'PlayStation Store request failed for locale [%s] with status %d.',
                $locale['locale'],
                $statusCode
            ));
        }
    }

    /**
     * @param  array{locale:string, region_code:string, currency:string, store_id:string, language:string, country:string}  $locale
     * @param  array{product_id:string, product_slug:string, title:string, platform:string, category:string, search_query:string|null}  $catalogEntry
     * @return string
     */
    protected function buildProductUrl(array $locale, array $catalogEntry): string
    {
        // If we have a product ID, use direct product endpoint
        if (! empty($catalogEntry['product_id'])) {
            return sprintf(
                '%s/container/%s/%s',
                $this->baseUrl,
                Str::upper($locale['country']),
                $catalogEntry['product_id']
            );
        }

        // Otherwise use search endpoint
        return sprintf(
            '%s/tumbler/%s/%s/999/STORE-MSF77008-ALLGAMES',
            $this->baseUrl,
            Str::upper($locale['country']),
            $locale['language']
        );
    }

    /**
     * @param  array<string, mixed>  $productData
     * @param  array{locale:string, region_code:string, currency:string, store_id:string, language:string, country:string}  $locale
     * @param  array{product_id:string, product_slug:string, title:string, platform:string, category:string, search_query:string|null}  $catalogEntry
     * @return array<int, array{deal_id:string, store_id:string, sale_price:float, normal_price:float, currency:string, region_code:string, last_change:int, extras:array<string, mixed>}>
     */
    protected function extractPricing(array $productData, array $locale, array $catalogEntry): array
    {
        $deals = [];

        // Handle container response (single product)
        $defaultSku = Arr::get($productData, 'default_sku');
        if (is_array($defaultSku)) {
            $price = $this->extractPriceFromSku($defaultSku, $locale);
            if ($price !== null) {
                $deals[] = $price;
            }
        }

        // Handle tumbler response (search results)
        $links = Arr::get($productData, 'links', []);
        if (is_array($links)) {
            foreach ($links as $link) {
                if (! is_array($link)) {
                    continue;
                }

                // Check if this link matches our search query
                if ($catalogEntry['search_query'] !== null) {
                    $name = Str::lower((string) Arr::get($link, 'name', ''));
                    if (! Str::contains($name, Str::lower($catalogEntry['search_query']))) {
                        continue;
                    }
                }

                $defaultSku = Arr::get($link, 'default_sku');
                if (is_array($defaultSku)) {
                    $price = $this->extractPriceFromSku($defaultSku, $locale);
                    if ($price !== null) {
                        $deals[] = $price;
                    }
                }
            }
        }

        return $deals;
    }

    /**
     * @param  array<string, mixed>  $sku
     * @param  array{locale:string, region_code:string, currency:string, store_id:string, language:string, country:string}  $locale
     * @return array{deal_id:string, store_id:string, sale_price:float, normal_price:float, currency:string, region_code:string, last_change:int, extras:array<string, mixed>}|null
     */
    protected function extractPriceFromSku(array $sku, array $locale): ?array
    {
        $skuId = (string) Arr::get($sku, 'id', '');
        $prices = Arr::get($sku, 'prices');

        if (! is_array($prices) || $skuId === '') {
            return null;
        }

        // Get base price
        $basePrice = null;
        $salePrice = null;

        foreach ($prices as $priceEntry) {
            if (! is_array($priceEntry)) {
                continue;
            }

            $priceValue = Arr::get($priceEntry, 'values.0.value');
            if (! is_numeric($priceValue)) {
                continue;
            }

            $priceType = (string) Arr::get($priceEntry, 'type', '');

            if ($priceType === 'base-price') {
                $basePrice = (float) $priceValue;
            } elseif ($priceType === 'sale-price' || $priceType === 'discount-price') {
                $salePrice = (float) $priceValue;
            }
        }

        if ($basePrice === null) {
            return null;
        }

        $finalSalePrice = $salePrice ?? $basePrice;
        $timestamp = now()->timestamp;

        return [
            'deal_id' => sprintf('psstore:%s:%s', Str::lower($locale['country']), $skuId),
            'store_id' => $locale['store_id'],
            'sale_price' => round($finalSalePrice, 2),
            'normal_price' => round($basePrice, 2),
            'currency' => $locale['currency'],
            'region_code' => $locale['region_code'],
            'last_change' => $timestamp,
            'extras' => [
                'raw_sku' => $sku,
                'locale' => $locale['locale'],
                'country' => $locale['country'],
            ],
        ];
    }
}
