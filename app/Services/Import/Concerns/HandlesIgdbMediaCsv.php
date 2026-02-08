<?php

declare(strict_types=1);

namespace App\Services\Import\Concerns;

use Illuminate\Support\Facades\DB;

trait HandlesIgdbMediaCsv
{
    private function processMediaIfPresent(string $path, string $basename, callable $attach, string $provider): int
    {
        // Check if file exists using findFile
        $file = $this->findFile($path, $basename);
        if (! $file) {
            // $this->line("  ⚠️  {$basename}: not found, skipping"); // Optional log
            return 0;
        }

        $this->info("  📥 {$basename}...");

        return $this->processMediaCsvStreaming($file, $provider, $attach);
    }

    private function processMediaCsvStreaming(string $file, string $provider, callable $attach): int
    {
        $handle = fopen($file, 'r');
        if (! $handle) {
            $this->warn("Could not open media file: {$file}");

            return 0;
        }

        $headers = fgetcsv($handle);
        if (! $headers) {
            fclose($handle);

            return 0;
        }

        // PRE-LOAD all game ID mappings into memory to avoid N+1 queries
        $gameIdMap = $this->preloadGameIdMappings($provider);
        if (empty($gameIdMap)) {
            $this->warn("No game ID mappings found - skipping media import for {$file}");
            fclose($handle);

            return 0;
        }

        // Check for resume support
        $resumeEnabled = (int) $this->command->option('resume') !== 0;
        $resetCheckpoint = (bool) $this->command->option('reset-checkpoint');

        if ($resetCheckpoint) {
            $this->forgetCheckpoint($file, $provider);
        }

        if ($resumeEnabled && ! $resetCheckpoint) {
            $this->maybeSeekToCheckpoint($handle, $file, $provider);
        }

        $totalRows = $this->countFileRows($file, true);
        $progressBar = $this->command->getOutput()->createProgressBar($totalRows);
        $this->configureProgressBar($progressBar, true);
        $progressBar->setMessage('0', 'errors');
        $progressBar->setMessage('0', 'skipped');

        $processed = 0;
        $errors = 0;
        $skipped = 0;

        $progressEvery = $this->progressChunk > 0 ? $this->progressChunk : 1000;
        $progressCounter = 0;
        $lastProgressAt = microtime(true);
        $advanceProgress = function () use ($progressBar, &$progressCounter, $progressEvery, &$lastProgressAt): void {
            $progressCounter++;
            $now = microtime(true);
            if ($progressCounter >= $progressEvery || ($now - $lastProgressAt) >= 2.0) {
                $progressBar->advance($progressCounter);
                $progressCounter = 0;
                $lastProgressAt = $now;
            }
        };

        $lastCheckpointAt = microtime(true);
        $lastCheckpointRows = 0;

        $maybeCheckpoint = function (bool $force = false) use ($handle, $file, $provider, $resumeEnabled, &$lastCheckpointAt, &$lastCheckpointRows, &$processed, &$skipped, &$errors): void {
            if (! $resumeEnabled) {
                return;
            }

            $rowsSince = ($processed + $skipped) - $lastCheckpointRows;
            $secondsSince = microtime(true) - $lastCheckpointAt;

            if (! $force && $rowsSince < self::CHECKPOINT_ROWS_INTERVAL && $secondsSince < self::CHECKPOINT_SECONDS_INTERVAL) {
                return;
            }

            $pos = ftell($handle);
            if (! is_int($pos) || $pos < 0) {
                return;
            }

            $this->storeCheckpoint($file, $provider, [
                'pos' => $pos,
                'processed' => $processed,
                'skipped' => $skipped,
                'errors' => $errors,
            ]);

            $lastCheckpointAt = microtime(true);
            $lastCheckpointRows = $processed + $skipped;
        };

        while (($row = fgetcsv($handle)) !== false) {
            $record = $this->combineCsvRow($headers, $row);
            if ($record === null) {
                $skipped++;
                $progressBar->setMessage((string) $skipped, 'skipped');
                $advanceProgress();
                $maybeCheckpoint();

                continue;
            }

            $gameId = (int) ($record['game_id'] ?? $record['id'] ?? 0);
            if ($gameId === 0 && isset($record['game'])) {
                $gameId = (int) $record['game'];
            }

            if ($gameId === 0) {
                $skipped++;

                continue;
            }

            // Check if we have this game in our mapping (VideoGame exists)
            if (! isset($gameIdMap[$gameId])) {
                // Game not imported, skip media
                $skipped++;
                $progressBar->setMessage((string) $skipped, 'skipped');
                $advanceProgress();
                $maybeCheckpoint();

                continue;
            }

            try {
                // We need a VideoGame object/stub to pass to attach.
                $gameStub = (object) ['id' => $gameIdMap[$gameId]];

                $attach($gameStub, $record);
                $processed++;
            } catch (\Throwable $e) {
                $errors++;
                $progressBar->setMessage((string) $errors, 'errors');
            }

            $advanceProgress();
            $maybeCheckpoint();
        }

        if ($progressCounter > 0) {
            $progressBar->advance($progressCounter);
        }

        $progressBar->finish();
        fclose($handle);

        if ($resumeEnabled) {
            $this->forgetCheckpoint($file, $provider);
        }

        return $processed;
    }

    private function preloadGameIdMappings(string $provider): array
    {
        return DB::table('video_games')
            ->where('provider', $provider)
            ->pluck('id', 'external_id')
            ->all();
    }

    private function combineCsvRow(array $headers, array $row): ?array
    {
        if (count($headers) !== count($row)) {
            return null;
        }

        return array_combine($headers, $row);
    }
}
