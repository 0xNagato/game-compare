<?php

namespace Tests\Unit\Services\PriceIngestion;

use App\Services\PriceIngestion\Providers\PlayStationStoreProvider;
use App\Services\PriceIngestion\Support\RequestHashLogger;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PlayStationStoreProviderTest extends TestCase
{
    public function test_fetch_deals_transforms_playstation_store_offers(): void
    {
        // Mock product response from PlayStation Store API
        $productResponse = [
            'id' => 'UP9000-PPSA03083_00-MARVELSSPIDER2',
            'name' => 'Marvel\'s Spider-Man 2',
            'default_sku' => [
                'id' => 'UP9000-PPSA03083_00-MARVELSSPIDER2',
                'prices' => [
                    [
                        'type' => 'base-price',
                        'values' => [
                            ['value' => 69.99],
                        ],
                    ],
                    [
                        'type' => 'sale-price',
                        'values' => [
                            ['value' => 49.99],
                        ],
                    ],
                ],
            ],
        ];

        Log::shouldReceive('channel')
            ->with('daily')
            ->andReturnSelf();

        Log::shouldReceive('info')
            ->with('price_ingest.request_success', \Mockery::type('array'))
            ->once();

        Http::fake([
            '*store.playstation.com*' => Http::response($productResponse, 200),
        ]);

        $provider = new PlayStationStoreProvider;

        $result = $provider->fetchDeals([
            'locales' => ['en-us'],
            'catalog_queries' => [
                [
                    'product_id' => 'UP9000-PPSA03083_00-MARVELSSPIDER2',
                    'product_slug' => 'marvels-spider-man-2',
                    'title' => 'Marvel\'s Spider-Man 2',
                    'platform' => 'PlayStation 5',
                    'category' => 'Game',
                ],
            ],
        ]);

        $this->assertArrayHasKey('results', $result);
        $this->assertCount(1, $result['results']);

        $entry = $result['results'][0];

        $this->assertSame('Marvel\'s Spider-Man 2', $entry['game']['title']);
        $this->assertSame('marvels-spider-man-2', $entry['game']['slug']);
        $this->assertSame('PlayStation 5', $entry['game']['platform']);
        $this->assertFalse($result['meta']['stub']);

        $this->assertCount(1, $entry['deals']);
        $deal = $entry['deals'][0];

        $this->assertSame(49.99, $deal['sale_price']);
        $this->assertSame(69.99, $deal['normal_price']);
        $this->assertSame('USD', $deal['currency']);
        $this->assertSame('US', $deal['region_code']);
        $this->assertStringStartsWith('psstore:us:', $deal['deal_id']);
    }

    public function test_fetch_deals_handles_multiple_locales(): void
    {
        $usResponse = [
            'default_sku' => [
                'id' => 'TEST-SKU-001',
                'prices' => [
                    [
                        'type' => 'base-price',
                        'values' => [['value' => 59.99]],
                    ],
                ],
            ],
        ];

        $gbResponse = [
            'default_sku' => [
                'id' => 'TEST-SKU-002',
                'prices' => [
                    [
                        'type' => 'base-price',
                        'values' => [['value' => 49.99]],
                    ],
                ],
            ],
        ];

        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('info')->twice();

        Http::fake(function ($request) use ($usResponse, $gbResponse) {
            $url = $request->url();

            if (str_contains($url, '/US/')) {
                return Http::response($usResponse, 200);
            }

            if (str_contains($url, '/GB/')) {
                return Http::response($gbResponse, 200);
            }

            return Http::response([], 404);
        });

        $provider = new PlayStationStoreProvider;

        $result = $provider->fetchDeals([
            'locales' => ['en-us', 'en-gb'],
            'catalog_queries' => [
                [
                    'product_id' => 'TEST-PRODUCT',
                    'product_slug' => 'test-game',
                    'title' => 'Test Game',
                    'platform' => 'PlayStation 5',
                    'category' => 'Game',
                ],
            ],
        ]);

        $this->assertCount(1, $result['results']);
        $this->assertCount(2, $result['results'][0]['deals']);

        $currencies = collect($result['results'][0]['deals'])->pluck('currency')->toArray();
        $this->assertContains('USD', $currencies);
        $this->assertContains('GBP', $currencies);
    }

    public function test_fetch_deals_logs_request_failure(): void
    {
        Log::shouldReceive('channel')
            ->with('daily')
            ->andReturnSelf();

        Log::shouldReceive('warning')
            ->with('price_ingest.request_failure', \Mockery::type('array'))
            ->once();

        Http::fake([
            '*' => Http::response('Internal Server Error', 500),
        ]);

        $provider = new PlayStationStoreProvider;

        $result = $provider->fetchDeals([
            'locales' => ['en-us'],
            'catalog_queries' => [
                [
                    'product_id' => 'FAIL-TEST',
                    'product_slug' => 'fail-game',
                    'title' => 'Fail Game',
                    'platform' => 'PlayStation 5',
                    'category' => 'Game',
                ],
            ],
        ]);

        // Should return empty results but not throw
        $this->assertCount(0, $result['results']);
    }

    public function test_fetch_deals_returns_empty_with_no_catalog(): void
    {
        $provider = new PlayStationStoreProvider;

        $result = $provider->fetchDeals([
            'locales' => ['en-us'],
            'catalog_queries' => [],
        ]);

        $this->assertCount(0, $result['results']);
        $this->assertSame('playstation_store', $result['meta']['provider']);
        $this->assertStringContainsString('No PlayStation Store catalog entries', $result['meta']['message']);
    }

    public function test_fetch_deals_returns_empty_with_no_locales(): void
    {
        $provider = new PlayStationStoreProvider;

        $result = $provider->fetchDeals([
            'locales' => [],
            'catalog_queries' => [
                [
                    'product_id' => 'TEST',
                    'product_slug' => 'test',
                    'title' => 'Test',
                    'platform' => 'PlayStation 5',
                    'category' => 'Game',
                ],
            ],
        ]);

        $this->assertCount(0, $result['results']);
        $this->assertStringContainsString('No PlayStation Store locale definitions', $result['meta']['message']);
    }
}
