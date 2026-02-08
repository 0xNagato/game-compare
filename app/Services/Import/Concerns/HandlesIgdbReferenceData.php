<?php

declare(strict_types=1);

namespace App\Services\Import\Concerns;

use Illuminate\Support\Facades\File;

trait HandlesIgdbReferenceData
{
    private function loadPlatformFamilyIdToNameMap(string $directory): void
    {
        $platformFamilies = $this->loadSimpleReferenceMap($directory, 'platform_families', 'platformFamilyIdToName');
        if ($platformFamilies !== []) {
            $this->platformFamilyIdToName = $platformFamilies;
        }
    }

    private function loadPlatformLogoIdToUrlMap(string $directory): void
    {
        $platformLogos = $this->loadSimpleReferenceMap($directory, 'platform_logos', 'platformLogoIdToUrl', 'url');
        if ($platformLogos !== []) {
            $this->platformLogoIdToUrl = $platformLogos;
        }
    }

    private function loadPlatformIdToNameMap(string $directory): void
    {
        $platforms = $this->loadSimpleReferenceMap($directory, 'platforms', 'platformIdToName');
        if ($platforms !== []) {
            $this->platformIdToName = $platforms;
        }
    }

    private function loadGenreIdToNameMap(string $directory): void
    {
        $genres = $this->loadSimpleReferenceMap($directory, 'genres', 'genreIdToName');
        if ($genres !== []) {
            $this->genreIdToName = $genres;
        }
    }

    private function loadSimpleReferenceMap(string $directory, string $endpoint, string $property, string $valueKey = 'name'): array
    {
        $file = $this->findFile($directory, $endpoint);
        if (! $file) {
            return [];
        }

        $json = File::get($file);
        if (! is_string($json) || trim($json) === '') {
            return [];
        }

        $payload = json_decode($json, true);
        if (! is_array($payload)) {
            return [];
        }

        $map = [];
        foreach ($payload as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? null;
            $value = $row[$valueKey] ?? null;

            if (! is_int($id) || ! is_string($value) || $value === '') {
                continue;
            }

            $map[$id] = $value;
        }

        $this->{$property} = $map;

        return $map;
    }

    private function loadAllReferenceData(string $directory): void
    {
        $this->loadPlatformFamilyIdToNameMap($directory);
        $this->loadPlatformLogoIdToUrlMap($directory);
        $this->loadPlatformIdToNameMap($directory);
        $this->loadGenreIdToNameMap($directory);
        $this->loadCompanyAndInvolvedCompanyMaps($directory);
        $this->loadSimpleReferenceMap($directory, 'game_modes', 'gameModeIdToName');
        $this->loadSimpleReferenceMap($directory, 'player_perspectives', 'playerPerspectiveIdToName');
        $this->loadSimpleReferenceMap($directory, 'themes', 'themeIdToName');
        $this->loadSimpleReferenceMap($directory, 'game_engines', 'gameEngineIdToName');
        $this->loadSimpleReferenceMap($directory, 'franchises', 'franchiseIdToName');
        $this->loadSimpleReferenceMap($directory, 'collections', 'collectionIdToName');
        $this->loadSimpleReferenceMap($directory, 'keywords', 'keywordIdToName');
        $this->loadSimpleReferenceMap($directory, 'languages', 'languageIdToName');
        $this->loadSimpleReferenceMap($directory, 'website_types', 'websiteTypeIdToName');
        $this->loadSimpleReferenceMap($directory, 'game_statuses', 'statusIdToName');
        $this->loadSimpleReferenceMap($directory, 'regions', 'regionIdToName');
    }

    private function loadCompanyAndInvolvedCompanyMaps(string $directory): void
    {
        $companiesFile = $this->findFile($directory, 'companies');
        $involvedCompaniesFile = $this->findFile($directory, 'involved_companies');

        if ($companiesFile && File::exists($companiesFile)) {
            $companies = json_decode(File::get($companiesFile), true);
            if (is_array($companies)) {
                foreach ($companies as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $id = $row['id'] ?? null;
                    $name = $row['name'] ?? null;
                    if (is_int($id) && is_string($name) && $name !== '') {
                        $this->companyIdToName[$id] = $name;
                    }
                }
            }
        }

        if ($involvedCompaniesFile && File::exists($involvedCompaniesFile)) {
            $involvedCompanies = json_decode(File::get($involvedCompaniesFile), true);
            if (is_array($involvedCompanies)) {
                foreach ($involvedCompanies as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $id = $row['id'] ?? null;
                    $company = $row['company'] ?? null;
                    $developer = $row['developer'] ?? false;
                    $publisher = $row['publisher'] ?? false;

                    if (is_int($id) && is_int($company)) {
                        $this->involvedCompanyCache[$id] = [
                            'company_id' => $company,
                            'developer' => (bool) $developer,
                            'publisher' => (bool) $publisher,
                        ];
                    }
                }
            }
        }
    }
}
