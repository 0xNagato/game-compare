<?php

namespace Tests\Unit\Services\PriceIngestion\Support;

use App\Services\PriceIngestion\Support\RequestHashLogger;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class RequestHashLoggerTest extends TestCase
{
    public function test_log_success_captures_request_and_response_hashes(): void
    {
        Log::shouldReceive('channel')
            ->with('daily')
            ->andReturnSelf();

        Log::shouldReceive('info')
            ->once()
            ->with('price_ingest.request_success', \Mockery::on(function ($data) {
                // Verify all required fields are present
                $this->assertArrayHasKey('provider', $data);
                $this->assertArrayHasKey('url', $data);
                $this->assertArrayHasKey('params', $data);
                $this->assertArrayHasKey('status_code', $data);
                $this->assertArrayHasKey('request_hash', $data);
                $this->assertArrayHasKey('response_hash', $data);
                $this->assertArrayHasKey('timestamp', $data);

                // Verify hash format (SHA-256 produces 64 character hex string)
                $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $data['request_hash']);
                $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $data['response_hash']);

                // Verify values
                $this->assertSame('test_provider', $data['provider']);
                $this->assertSame('https://api.example.com/test', $data['url']);
                $this->assertSame(200, $data['status_code']);

                return true;
            }));

        RequestHashLogger::logSuccess(
            'test_provider',
            'https://api.example.com/test',
            ['param1' => 'value1'],
            200,
            '{"result": "success"}'
        );
    }

    public function test_log_success_works_without_response_body(): void
    {
        Log::shouldReceive('channel')
            ->with('daily')
            ->andReturnSelf();

        Log::shouldReceive('info')
            ->once()
            ->with('price_ingest.request_success', \Mockery::on(function ($data) {
                $this->assertArrayHasKey('request_hash', $data);
                $this->assertNull($data['response_hash']);

                return true;
            }));

        RequestHashLogger::logSuccess(
            'test_provider',
            'https://api.example.com/test',
            [],
            200
        );
    }

    public function test_log_failure_captures_request_hash_and_error(): void
    {
        Log::shouldReceive('channel')
            ->with('daily')
            ->andReturnSelf();

        Log::shouldReceive('warning')
            ->once()
            ->with('price_ingest.request_failure', \Mockery::on(function ($data) {
                $this->assertArrayHasKey('provider', $data);
                $this->assertArrayHasKey('url', $data);
                $this->assertArrayHasKey('params', $data);
                $this->assertArrayHasKey('status_code', $data);
                $this->assertArrayHasKey('request_hash', $data);
                $this->assertArrayHasKey('error', $data);
                $this->assertArrayHasKey('timestamp', $data);

                // Verify hash format
                $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $data['request_hash']);

                // Verify values
                $this->assertSame('test_provider', $data['provider']);
                $this->assertSame(500, $data['status_code']);
                $this->assertSame('Internal Server Error', $data['error']);

                return true;
            }));

        RequestHashLogger::logFailure(
            'test_provider',
            'https://api.example.com/test',
            ['param1' => 'value1'],
            500,
            'Internal Server Error'
        );
    }

    public function test_same_request_generates_same_hash(): void
    {
        $hash1 = null;
        $hash2 = null;

        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('info')->twice()->with('price_ingest.request_success', \Mockery::on(function ($data) use (&$hash1, &$hash2) {
            if ($hash1 === null) {
                $hash1 = $data['request_hash'];
            } else {
                $hash2 = $data['request_hash'];
            }

            return true;
        }));

        RequestHashLogger::logSuccess('provider', 'https://api.test.com', ['key' => 'value'], 200, 'response');
        RequestHashLogger::logSuccess('provider', 'https://api.test.com', ['key' => 'value'], 200, 'response');

        $this->assertNotNull($hash1);
        $this->assertNotNull($hash2);
        $this->assertSame($hash1, $hash2);
    }

    public function test_different_requests_generate_different_hashes(): void
    {
        $hash1 = null;
        $hash2 = null;

        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('info')->twice()->with('price_ingest.request_success', \Mockery::on(function ($data) use (&$hash1, &$hash2) {
            if ($hash1 === null) {
                $hash1 = $data['request_hash'];
            } else {
                $hash2 = $data['request_hash'];
            }

            return true;
        }));

        RequestHashLogger::logSuccess('provider', 'https://api.test.com', ['key' => 'value1'], 200, 'response');
        RequestHashLogger::logSuccess('provider', 'https://api.test.com', ['key' => 'value2'], 200, 'response');

        $this->assertNotNull($hash1);
        $this->assertNotNull($hash2);
        $this->assertNotSame($hash1, $hash2);
    }
}
