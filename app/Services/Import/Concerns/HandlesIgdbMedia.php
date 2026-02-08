<?php

declare(strict_types=1);

namespace App\Services\Import\Concerns;

trait HandlesIgdbMedia
{
    private function addImageMedia(object $videoGame, array $data, string $collection, bool $isThumbnail): void
    {
        try {
            $url = $data['url'] ?? null;
            $imageId = $data['image_id'] ?? null;

            if (! $url && is_string($imageId) && $imageId !== '') {
                $url = "https://images.igdb.com/igdb/image/upload/t_1080p/{$imageId}.jpg";
            }

            if (! $url) {
                return;
            }

            if (str_starts_with($url, '//')) {
                $url = 'https:'.$url;
            }

            // Generate all size variants for IGDB images
            $allUrls = [$url]; // Start with original URL

            if (str_contains($url, 'images.igdb.com')) {
                // Extract base URL pattern
                $baseUrl = preg_replace('/\/t_[a-z_]+\//', '/', $url);

                if (! is_string($imageId) || $imageId === '') {
                    $imageId = $this->extractIgdbImageIdFromUrl($baseUrl);
                }

                if (is_string($imageId) && $imageId !== '') {
                    // Generate all available IGDB sizes
                    $sizes = match ($collection) {
                        'cover_images' => [
                            't_cover_small',      // 90×128
                            't_cover_big',        // 264×374
                            't_720p',             // 1280×720
                            't_1080p',            // 1920×1080 (primary)
                        ],
                        'screenshots' => [
                            't_thumb',            // 90×90
                            't_screenshot_med',   // 569×320
                            't_screenshot_big',   // 889×500
                            't_screenshot_huge',  // 1280×720 (primary)
                            't_1080p',            // 1920×1080
                        ],
                        'artworks' => [
                            't_thumb',            // 90×90
                            't_720p',             // 1280×720
                            't_1080p',            // 1920×1080 (primary)
                        ],
                        default => [
                            't_thumb',            // 90×90
                            't_720p',             // 1280×720 (primary)
                        ],
                    };

                    // Build URL for each size
                    $allUrls = array_map(
                        fn ($size) => "https://images.igdb.com/igdb/image/upload/{$size}/{$imageId}.jpg",
                        $sizes
                    );
                }
            }

            // Aggregate images in-memory per video_game_id
            $gameId = $videoGame->id;

            // Skip if invalid game ID (must be a positive integer)
            if (! $gameId || ! is_numeric($gameId) || $gameId <= 0) {
                return;
            }

            if (! isset($this->imageBatch[$gameId])) {
                $this->imageBatch[$gameId] = [
                    'urls' => [],
                    'metadata' => [
                        'collections' => [],
                        'thumbnails' => [],
                        'details' => [],
                    ],
                ];
            }

            // Add all size variants (avoid duplicates)
            foreach ($allUrls as $variantUrl) {
                if (! in_array($variantUrl, $this->imageBatch[$gameId]['urls'], true)) {
                    $this->imageBatch[$gameId]['urls'][] = $variantUrl;
                }
            }

            // Aggregate metadata
            if (! in_array($collection, $this->imageBatch[$gameId]['metadata']['collections'], true)) {
                $this->imageBatch[$gameId]['metadata']['collections'][] = $collection;
            }
            $this->imageBatch[$gameId]['metadata']['thumbnails'][] = $isThumbnail;

            // Store detail with all size variants
            $detailWithSizes = array_merge($data, ['size_variants' => $allUrls, 'collection' => $collection, 'is_thumbnail' => $isThumbnail]);
            $this->imageBatch[$gameId]['metadata']['details'][] = $detailWithSizes;

            // Flush when batch reaches size limit
            if (count($this->imageBatch) >= self::MEDIA_BATCH_SIZE) {
                $this->flushImageBatch();
            }
        } catch (\Exception) {
            // Skip silently
        }
    }

    private function addVideoMedia(object $videoGame, array $data): void
    {
        try {
            $videoId = $data['video_id'] ?? null;
            if (! $videoId) {
                return;
            }

            // Skip devlogs as requested
            $name = $data['name'] ?? '';
            if (is_string($name) && stripos($name, 'devlog') !== false) {
                return;
            }

            $provider = $data['provider'] ?? 'youtube';

            // Aggregate videos in-memory per video_game_id
            $gameId = $videoGame->id;

            // Skip if invalid game ID (must be a positive integer)
            if (! $gameId || ! is_numeric($gameId) || $gameId <= 0) {
                return;
            }

            if (! isset($this->videoBatch[$gameId])) {
                $this->videoBatch[$gameId] = [
                    'urls' => [],
                    'provider' => $provider,
                    'metadata' => [],
                ];
            }

            // Avoid duplicate video IDs
            // Store full URL if provider is youtube
            $videoUrl = $provider === 'youtube' ? "https://www.youtube.com/watch?v={$videoId}" : $videoId;

            if (! in_array($videoUrl, $this->videoBatch[$gameId]['urls'], true)) {
                $this->videoBatch[$gameId]['urls'][] = $videoUrl;
            }

            $this->videoBatch[$gameId]['metadata'][] = $data;

            // Flush when batch reaches size limit
            if (count($this->videoBatch) >= self::MEDIA_BATCH_SIZE) {
                $this->flushVideoBatch();
            }
        } catch (\Exception) {
            // Skip silently
        }
    }

    /**
     * @param  array<int, string>  $existing
     * @param  array<int, string>  $incoming
     * @return array<int, string>
     */
    private function mergeUniqueStrings(array $existing, array $incoming): array
    {
        $merged = [];
        foreach (array_merge($existing, $incoming) as $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }

            if (! in_array($value, $merged, true)) {
                $merged[] = $value;
            }
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeImageMetadata(array $existing, array $incoming): array
    {
        return [
            'collections' => $this->mergeUniqueStrings($existing['collections'] ?? [], $incoming['collections'] ?? []),
            'thumbnails' => array_merge($existing['thumbnails'] ?? [], $incoming['thumbnails'] ?? []),
            'details' => $this->dedupeMediaDetails(array_merge($existing['details'] ?? [], $incoming['details'] ?? [])),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     * @return array<int, array<string, mixed>>
     */
    private function dedupeMediaDetails(array $details): array
    {
        $deduped = [];
        $seen = [];

        foreach ($details as $detail) {
            $key = json_encode([
                $detail['external_id'] ?? null,
                $detail['url'] ?? null,
                $detail['image_id'] ?? null,
                $detail['video_id'] ?? null,
                $detail['collection'] ?? null,
            ]);

            if (! isset($seen[$key])) {
                $deduped[] = $detail;
                $seen[$key] = true;
            }
        }

        return $deduped;
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     * @return array<string, mixed>
     */
    private function pickImagePrimaryDetail(array $details): array
    {
        foreach ($details as $detail) {
            if (($detail['collection'] ?? null) === 'cover_images') {
                return $detail;
            }
        }

        return $details[0] ?? [];
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeVideoMetadata(array $existing, array $incoming): array
    {
        return [
            'details' => $this->dedupeMediaDetails(array_merge($existing['details'] ?? [], $incoming['details'] ?? [])),
        ];
    }

    private function extractIgdbImageIdFromUrl(string $url): ?string
    {
        if (! str_contains($url, 'images.igdb.com')) {
            return null;
        }

        $parts = explode('/', trim($url, '/'));
        $filename = end($parts);
        if (! is_string($filename)) {
            return null;
        }

        $imageId = str_replace('.jpg', '', $filename);

        return $imageId !== '' ? $imageId : null;
    }
}
