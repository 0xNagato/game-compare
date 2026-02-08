<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

class DashboardMediaService
{
    public function extractMediaFromPayload(array $payload): array
    {
        $baseUrl = 'https://images.igdb.com/igdb/image/upload/';

        // Extract cover - IGDB stores cover as string ID, not object
        $cover = null;
        if (! empty($payload['cover'])) {
            $imageId = is_string($payload['cover']) ? $payload['cover'] : $payload['cover']['image_id'] ?? null;
            if ($imageId) {
                $cover = [
                    'url' => $baseUrl.'t_1080p/co'.base_convert($imageId, 10, 36).'.webp',
                    'width' => 1080,
                    'height' => 1440,
                    'external_id' => $imageId,
                ];
            }
        }

        // Extract screenshots - IGDB stores as array of string IDs
        $screenshots = [];
        if (! empty($payload['screenshots']) && is_array($payload['screenshots'])) {
            foreach (array_slice($payload['screenshots'], 0, 20) as $screenshotId) {
                if (is_string($screenshotId) || is_numeric($screenshotId)) {
                    $screenshots[] = [
                        'url' => $baseUrl.'t_1080p/sc'.base_convert($screenshotId, 10, 36).'.webp',
                        'width' => 1920,
                        'height' => 1080,
                        'external_id' => $screenshotId,
                    ];
                }
            }
        }

        // Extract artworks - IGDB stores as array of string IDs
        $artworks = [];
        if (! empty($payload['artworks']) && is_array($payload['artworks'])) {
            foreach (array_slice($payload['artworks'], 0, 10) as $artworkId) {
                if (is_string($artworkId) || is_numeric($artworkId)) {
                    $artworks[] = [
                        'url' => $baseUrl.'t_1080p/ar'.base_convert($artworkId, 10, 36).'.webp',
                        'width' => 1920,
                        'height' => 1080,
                        'external_id' => $artworkId,
                    ];
                }
            }
        }

        // Extract videos/trailers
        $trailers = [];
        if (! empty($payload['videos']) && is_array($payload['videos'])) {
            foreach (array_slice($payload['videos'], 0, 5) as $video) {
                if (! empty($video['video_id'])) {
                    $trailers[] = [
                        'video_id' => $video['video_id'],
                        'name' => $video['name'] ?? 'Trailer',
                        'checksum' => $video['checksum'] ?? null,
                    ];
                }
            }
        }

        // Determine the best Hero URL (Artwork > Screenshot > Cover)
        $heroUrl = null;
        if (! empty($artworks)) {
            $heroUrl = $baseUrl.'t_original/ar'.base_convert($artworks[0]['external_id'], 10, 36).'.webp';
        } elseif (! empty($screenshots)) {
            $heroUrl = $baseUrl.'t_original/sc'.base_convert($screenshots[0]['external_id'], 10, 36).'.webp';
        } elseif ($cover) {
            $heroUrl = $baseUrl.'t_original/co'.base_convert($cover['external_id'], 10, 36).'.webp';
        }

        return [
            'cover' => $cover,
            'screenshots' => $screenshots,
            'artworks' => $artworks,
            'trailers' => $trailers,
            'hero_url' => $heroUrl,
            'cover_url_high_res' => $cover ? $baseUrl.'t_1080p/co'.base_convert($cover['external_id'], 10, 36).'.webp' : null,
            'cover_url_mobile' => $cover ? $baseUrl.'t_cover_big/co'.base_convert($cover['external_id'], 10, 36).'.webp' : null,
            'summary' => [
                'images' => [
                    'has_cover' => ! empty($cover),
                    'has_screenshots' => ! empty($screenshots),
                    'has_artworks' => ! empty($artworks),
                    'total_count' => count($screenshots) + count($artworks) + ($cover ? 1 : 0),
                    'hero_url' => $heroUrl,
                ],
                'videos' => [
                    'has_trailers' => ! empty($trailers),
                    'total_count' => count($trailers),
                ],
            ],
        ];
    }

    public function getCoverFromPayload(array $payload): array
    {
        $baseUrl = 'https://images.igdb.com/igdb/image/upload/';
        $result = [
            'cover_url' => null,
            'cover_url_thumb' => null,
        ];

        if (! empty($payload['cover'])) {
            $imageId = is_string($payload['cover']) ? $payload['cover'] : $payload['cover']['image_id'] ?? null;
            if ($imageId) {
                // Use t_1080p for high quality covers
                $result['cover_url'] = $baseUrl.'t_1080p/co'.base_convert($imageId, 10, 36).'.webp';
                $result['cover_url_thumb'] = $baseUrl.'t_thumb/co'.base_convert($imageId, 10, 36).'.webp';
            }
        }

        return $result;
    }

    public function upscaleIgdbImage(?string $url, string $target = 't_cover_big'): ?string
    {
        if (! $url) {
            return null;
        }

        if (! str_contains($url, 'images.igdb.com')) {
            return $url;
        }

        return preg_replace('/t_[a-z_]+\//', $target.'/', $url);
    }
}
