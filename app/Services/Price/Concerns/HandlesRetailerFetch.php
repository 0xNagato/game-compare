<?php

declare(strict_types=1);

namespace App\Services\Price\Concerns;

trait HandlesRetailerFetch
{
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
}
