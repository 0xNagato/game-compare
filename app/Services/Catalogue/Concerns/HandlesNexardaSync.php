<?php

declare(strict_types=1);

namespace App\Services\Catalogue\Concerns;

use App\Models\Product;
use App\Models\Retailer;
use App\Models\VideoGame;
use App\Models\VideoGamePrice;
use App\Models\VideoGameTitle;
use App\Models\VideoGameTitleSource;
use App\Services\Nexarda\NexardaClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

trait HandlesNexardaSync
{
    private function sanitizeNexardaSlug(?string $slug): ?string
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $trimmed = ltrim($slug, '/');

        return $trimmed !== '' ? $trimmed : null;
    }

    public function syncNexarda(int $limit = 100, bool $all = false, string $currency = 'USD'): int
    {
        $client = app(NexardaClient::class);
        $query = VideoGameTitleSource::where('provider', 'nexarda')
            ->whereNotNull('provider_item_id');

        if (! $all) {
            $query->limit($limit);
        }

        $sources = $query->get();
        $processed = 0;

        foreach ($sources as $source) {
            try {
                $this->processNexardaSource($client, $source, $currency);
                $processed++;
                usleep(500000); // Rate limiting
            } catch (Throwable) {
                continue;
            }
        }

        return $processed;
    }

    public function backfillNexarda(int $limit = 100, string $currency = 'USD'): int
    {
        $client = app(NexardaClient::class);
        $titles = VideoGameTitle::whereDoesntHave('sources', function ($q) {
            $q->where('provider', 'nexarda');
        })
            ->limit($limit)
            ->get();

        $processed = 0;
        foreach ($titles as $title) {
            try {
                $results = $client->search($title->name);
                if (empty($results['results'])) {
                    continue;
                }

                $match = $results['results'][0];
                $source = VideoGameTitleSource::updateOrCreate(
                    [
                        'video_game_title_id' => $title->id,
                        'provider' => 'nexarda',
                    ],
                    [
                        'provider_item_id' => (string) $match['id'],
                        'name' => $match['name'],
                        'slug' => $match['slug'] ?? null,
                        'external_id' => (int) $match['id'],
                        'updated_at' => now(),
                    ]
                );

                $this->processNexardaSource($client, $source, $currency);
                $processed++;
                usleep(500000);
            } catch (Throwable) {
                continue;
            }
        }

        return $processed;
    }

    public function ingestNexardaCatalogue(?string $path = null): int
    {
        $path = $path ?? base_path('nexarda_product_catalogue.json');
        if (! file_exists($path)) {
            return 0;
        }

        $data = json_decode(file_get_contents($path), true);
        $games = $data['games'] ?? [];
        $processed = 0;
        $now = now();
        $retailerCache = [];

        foreach (array_chunk($games, 200) as $chunk) {
            DB::transaction(function () use ($chunk, $now, &$processed, &$retailerCache) {
                foreach ($chunk as $row) {
                    $name = $row['name'];
                    $slug = Str::slug($name);
                    if ($slug === '') {
                        $slug = 'nexarda-'.$row['id'];
                    }

                    $product = Product::firstOrCreate(
                        ['name' => $name],
                        ['slug' => $slug, 'type' => 'video_game']
                    );

                    $title = VideoGameTitle::firstOrCreate(
                        ['product_id' => $product->id, 'slug' => $slug],
                        ['name' => $name]
                    );

                    $source = VideoGameTitleSource::updateOrCreate(
                        [
                            'video_game_title_id' => $title->id,
                            'provider' => 'nexarda',
                        ],
                        [
                            'provider_item_id' => (string) $row['id'],
                            'name' => $name,
                            'slug' => $row['slug'] ?? null,
                            'external_id' => (int) $row['id'],
                            'raw_payload' => json_encode($row),
                            'updated_at' => $now,
                        ]
                    );

                    $videoGame = VideoGame::updateOrCreate(
                        [
                            'video_game_title_id' => $title->id,
                            'provider' => 'nexarda',
                            'external_id' => (int) $row['id'],
                        ],
                        [
                            'name' => $name,
                            'slug' => $slug,
                            'attributes' => json_encode([
                                'platform' => [],
                                'nexarda_slug' => $row['slug'] ?? null,
                            ]),
                            'updated_at' => $now,
                        ]
                    );

                    $priceRows = [];
                    foreach ($row['prices'] as $cur => $val) {
                        if ($val === 'unavailable') {
                            continue;
                        }

                        $code = strtoupper($cur);
                        $retailerSlug = 'nexarda_'.strtolower($code);

                        if (! isset($retailerCache[$retailerSlug])) {
                            $retailerCache[$retailerSlug] = Retailer::firstOrCreate(
                                ['slug' => $retailerSlug],
                                ['name' => "Nexarda {$code} (Catalogue)"]
                            );
                        }

                        $priceRows[] = [
                            'video_game_id' => $videoGame->id,
                            'currency' => $code,
                            'country_code' => $this->getCountryForCurrency($code),
                            'amount_minor' => (int) round(((float) $val) * 100),
                            'retailer' => $retailerCache[$retailerSlug]->name,
                            'recorded_at' => $now,
                            'is_active' => true,
                            'metadata' => json_encode([
                                'src' => 'nexarda_catalogue',
                                'discount_percent' => $row['discounts'][$cur] ?? 0,
                            ]),
                            'updated_at' => $now,
                        ];
                    }

                    if (! empty($priceRows)) {
                        VideoGamePrice::upsert(
                            $priceRows,
                            ['video_game_id', 'retailer', 'country_code'],
                            ['currency', 'amount_minor', 'recorded_at', 'is_active', 'metadata', 'updated_at']
                        );
                    }
                    $processed++;
                }
            });
        }

        return $processed;
    }

    private function processNexardaSource(NexardaClient $client, VideoGameTitleSource $source, string $currency): void
    {
        $data = $client->getPrices($source->provider_item_id, $currency);
        if (empty($data['prices']['list'])) {
            return;
        }

        $source->update([
            'raw_payload' => json_encode($data),
            'updated_at' => now(),
        ]);

        $videoGame = VideoGame::where('video_game_title_id', $source->video_game_title_id)
            ->where('provider', 'nexarda')
            ->first() ?? VideoGame::where('video_game_title_id', $source->video_game_title_id)->first();

        if (! $videoGame) {
            return;
        }

        $now = now();
        $priceRows = [];

        foreach ($data['prices']['list'] as $offer) {
            $storeName = $offer['store']['name'] ?? 'Unknown Store';
            $retailerSlug = 'nexarda_'.Str::slug($storeName);

            $retailer = Retailer::firstOrCreate(
                ['slug' => $retailerSlug],
                ['name' => $storeName.' (via Nexarda)']
            );

            $amount = (int) round(($offer['price'] ?? 0) * 100);
            if ($amount <= 0) {
                continue;
            }

            $priceRows[] = [
                'video_game_id' => $videoGame->id,
                'currency' => strtoupper($currency),
                'country_code' => 'US',
                'amount_minor' => $amount,
                'retailer' => $retailer->name,
                'url' => $offer['url'] ?? $source->provider_url,
                'recorded_at' => $now,
                'is_active' => true,
                'metadata' => json_encode([
                    'src' => 'nexarda_live',
                    'store' => $storeName,
                    'is_sale' => ($offer['price'] < ($data['prices']['highest'] ?? 0)),
                ]),
                'updated_at' => $now,
            ];
        }

        if (! empty($priceRows)) {
            VideoGamePrice::upsert(
                $priceRows,
                ['video_game_id', 'retailer', 'country_code'],
                ['currency', 'amount_minor', 'recorded_at', 'is_active', 'metadata', 'updated_at']
            );
        }
    }

    private function getCountryForCurrency(string $currency): string
    {
        return match ($currency) {
            'USD' => 'US',
            'EUR' => 'EU',
            'GBP' => 'GB',
            default => 'US',
        };
    }

    private function buildNexardaUrl(?string $slug): ?string
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        if (str_starts_with($slug, 'http://') || str_starts_with($slug, 'https://')) {
            return $slug;
        }

        return 'https://www.nexarda.com/'.ltrim($slug, '/');
    }
}
