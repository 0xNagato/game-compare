<?php

namespace App\Services\PriceIngestion\Support;

use Illuminate\Support\Facades\Log;

class RequestHashLogger
{
    /**
     * Log a successful HTTP request with hash information
     *
     * @param  string  $provider
     * @param  string  $url
     * @param  array<string, mixed>  $params
     * @param  int  $statusCode
     * @param  string|null  $responseBody
     * @return void
     */
    public static function logSuccess(
        string $provider,
        string $url,
        array $params,
        int $statusCode,
        ?string $responseBody = null
    ): void {
        $requestHash = self::generateRequestHash($url, $params);
        $responseHash = $responseBody ? self::generateResponseHash($responseBody) : null;

        Log::channel('daily')->info('price_ingest.request_success', [
            'provider' => $provider,
            'url' => $url,
            'params' => $params,
            'status_code' => $statusCode,
            'request_hash' => $requestHash,
            'response_hash' => $responseHash,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Log a failed HTTP request with hash information
     *
     * @param  string  $provider
     * @param  string  $url
     * @param  array<string, mixed>  $params
     * @param  int|null  $statusCode
     * @param  string|null  $error
     * @return void
     */
    public static function logFailure(
        string $provider,
        string $url,
        array $params,
        ?int $statusCode = null,
        ?string $error = null
    ): void {
        $requestHash = self::generateRequestHash($url, $params);

        Log::channel('daily')->warning('price_ingest.request_failure', [
            'provider' => $provider,
            'url' => $url,
            'params' => $params,
            'status_code' => $statusCode,
            'request_hash' => $requestHash,
            'error' => $error,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Generate a hash for the request (URL + params)
     *
     * @param  string  $url
     * @param  array<string, mixed>  $params
     * @return string
     */
    protected static function generateRequestHash(string $url, array $params): string
    {
        $requestData = json_encode([
            'url' => $url,
            'params' => $params,
        ]);

        return hash('sha256', $requestData);
    }

    /**
     * Generate a hash for the response body
     *
     * @param  string  $responseBody
     * @return string
     */
    protected static function generateResponseHash(string $responseBody): string
    {
        return hash('sha256', $responseBody);
    }
}
