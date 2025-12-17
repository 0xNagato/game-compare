# PlayStation Store Provider Implementation

## Overview

The PlayStation Store Provider enables price ingestion from PlayStation Store's unofficial API endpoints. It implements hash-based request/response tracking to ensure data integrity and facilitate debugging.

## Features

### 1. Request/Response Hash Capture
- **SHA-256 Hashing**: All API requests and responses are hashed using SHA-256
- **Request Hash**: Generated from URL + parameters
- **Response Hash**: Generated from the response body
- **Purpose**: Enable deduplication, caching, and debugging of API interactions

### 2. Comprehensive Logging
- **Success Logs**: Captures successful requests with:
  - Provider name
  - Request URL and parameters
  - HTTP status code
  - Request and response hashes
  - Timestamp
  
- **Failure Logs**: Captures failed requests with:
  - Provider name
  - Request URL and parameters
  - HTTP status code (if available)
  - Error message
  - Request hash
  - Timestamp

### 3. Multi-Locale Support
The provider supports all major PlayStation Store regions:
- Americas: US, CA, MX, BR, AR, CL, PE
- Europe: GB, IE, DE, FR, ES, IT, PT, NL, BE, SE, NO, DK, FI, PL, CZ
- Middle East: AE, SA
- Asia-Pacific: IN, JP, KR, SG, HK, TW, AU, NZ

## Usage

### Configuration

Add catalog queries to `config/pricing.php`:

```php
'playstation_store' => [
    'enabled' => true, // Set to true to enable
    'options' => [
        'locales' => ['en-us', 'en-gb', 'ja-jp'],
        'catalog_queries' => [
            [
                'product_id' => 'UP9000-PPSA03083_00-MARVELSSPIDER2',
                'product_slug' => 'marvels-spider-man-2',
                'title' => 'Marvel\'s Spider-Man 2',
                'platform' => 'PlayStation 5',
                'category' => 'Game',
            ],
            // Or use search-based approach
            [
                'product_slug' => 'god-of-war-ragnarok',
                'title' => 'God of War Ragnarök',
                'platform' => 'PlayStation 5',
                'category' => 'Game',
                'search_query' => 'God of War Ragnarok',
            ],
        ],
    ],
],
```

### Programmatic Usage

```php
use App\Services\PriceIngestion\Providers\PlayStationStoreProvider;

$provider = new PlayStationStoreProvider();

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

// Access results
foreach ($result['results'] as $entry) {
    echo "Game: {$entry['game']['title']}\n";
    foreach ($entry['deals'] as $deal) {
        echo "  Price: {$deal['currency']} {$deal['sale_price']}\n";
    }
}
```

## Request Hash Logger

The `RequestHashLogger` utility provides centralized hash-based logging for all price ingestion providers.

### Methods

#### `logSuccess()`
Logs a successful HTTP request with hash information.

```php
use App\Services\PriceIngestion\Support\RequestHashLogger;

RequestHashLogger::logSuccess(
    provider: 'playstation_store',
    url: 'https://store.playstation.com/api/...',
    params: ['locale' => 'en-us'],
    statusCode: 200,
    responseBody: '{"data": "..."}'
);
```

#### `logFailure()`
Logs a failed HTTP request with hash information.

```php
RequestHashLogger::logFailure(
    provider: 'playstation_store',
    url: 'https://store.playstation.com/api/...',
    params: ['locale' => 'en-us'],
    statusCode: 500,
    error: 'Internal Server Error'
);
```

## Log Output Examples

### Success Log
```json
{
    "provider": "playstation_store",
    "url": "https://store.playstation.com/store/api/chihiro/00_09_000/container/US/UP9000-PPSA03083_00-MARVELSSPIDER2",
    "params": [],
    "status_code": 200,
    "request_hash": "a7ffc6f8bf1ed76651c14756a061d662f580ff4de43b49fa82d80a4b80f8434a",
    "response_hash": "5d41402abc4b2a76b9719d911017c592",
    "timestamp": "2024-01-15T10:30:00+00:00"
}
```

### Failure Log
```json
{
    "provider": "playstation_store",
    "url": "https://store.playstation.com/store/api/chihiro/00_09_000/container/US/INVALID",
    "params": [],
    "status_code": 404,
    "request_hash": "b8f3c6f8bf1ed76651c14756a061d662f580ff4de43b49fa82d80a4b80f8434a",
    "error": "HTTP 404: Product not found",
    "timestamp": "2024-01-15T10:31:00+00:00"
}
```

## Error Handling

The provider gracefully handles various error scenarios:

1. **API Errors**: Logs failure and continues with next product/locale
2. **Invalid Responses**: Throws `ProviderException` with descriptive message
3. **Network Timeouts**: Configurable timeout (default: 15 seconds)
4. **Missing Data**: Returns empty results with informative metadata

## Rate Limiting

**Important**: The PlayStation Store API is unofficial and should be used responsibly.

- **Recommended**: ≤ 15 requests/minute per locale
- **Configuration**: Set `rate_limit_per_minute` in `config/pricing.php`
- **Best Practice**: Implement caching and avoid unnecessary requests

## Testing

Run the test suite:

```bash
php artisan test --filter=PlayStationStoreProvider
php artisan test --filter=RequestHashLogger
```

## Security Considerations

1. **Hash Verification**: Use request/response hashes to detect man-in-the-middle attacks
2. **Rate Limiting**: Prevent abuse and respect API provider's infrastructure
3. **Error Logging**: Sensitive data is not logged in error messages
4. **HTTPS Only**: All requests use HTTPS encryption

## Troubleshooting

### No Results Returned

Check logs for:
1. Request hash to identify duplicate/cached requests
2. Response hash to verify data integrity
3. Status codes to identify API issues

### Slow Performance

1. Reduce number of locales
2. Implement caching based on request hashes
3. Increase timeout if network is slow

### API Errors

Common issues:
- **404**: Product ID not found (check product_id format)
- **429**: Rate limit exceeded (reduce request frequency)
- **500**: PlayStation Store API issue (retry later)

## Future Enhancements

Potential improvements:
1. Cache responses using response hash as key
2. Deduplicate requests using request hash
3. Track API reliability metrics
4. Implement automatic retry with exponential backoff
