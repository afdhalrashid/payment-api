# Token-Based Idempotency Implementation

## Overview

This system implements a **token-based idempotency approach** where idempotency keys are generated deterministically from:
- User's unique token (from auth system)
- Request method + path + body
- Secret salt (shared between client and server)

## Algorithm

```
idempotencyKey = SHA-256(userToken + requestMethod + requestPath + sortedRequestBody + salt)
```

## Benefits Over Random UUIDs

| Feature | Random UUID | Token-Based Hash |
|---------|-------------|------------------|
| **Security** | ❌ No auth verification | ✅ Requires valid user token |
| **Automatic Deduplication** | ❌ Client must store & reuse | ✅ Same request = same key automatically |
| **Auditability** | ❌ Can't trace to user | ✅ Key tied to specific user |
| **Replay Attack Protection** | ⚠️ Limited | ✅ Keys expire after 24h |
| **Client Complexity** | ⚠️ Must manage key storage | ✅ Can be computed on-demand |

## How It Works

### 1. Server-Side (Automatic)

Client sends `User-Token` header only:

```bash
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: user-abc-123-xyz" \
  -H "Content-Type: application/json" \
  -d '{"user_id": 1, "items": [{"product_id": 1, "quantity": 2}]}'
```

**Backend automatically:**
1. Receives request with `User-Token`
2. Normalizes request data (sorts JSON keys)
3. Computes: `SHA-256(token + method + path + body + salt)`
4. Uses computed hash as idempotency key
5. Checks Redis cache for duplicate
6. Processes request or returns cached response

### 2. Client-Side (Pre-computed)

Client generates key before sending:

```javascript
const userToken = 'user-abc-123-xyz';
const salt = 'your-company-secret-salt';
const requestData = {
  method: 'POST',
  path: 'api/v1/orders',
  body: { user_id: 1, items: [{product_id: 1, quantity: 2}] }
};

const idempotencyKey = generateHash(userToken, requestData, salt);

fetch('http://localhost:8000/api/v1/orders', {
  headers: {
    'User-Token': userToken,
    'Idempotency-Key': idempotencyKey
  }
});
```

**Backend:**
1. Receives both `User-Token` and `Idempotency-Key`
2. Optionally verifies key matches expected hash
3. Uses provided key for caching

## Configuration

### Environment Variables

```env
# .env
IDEMPOTENCY_TTL=86400          # 24 hours cache
IDEMPOTENCY_SALT=your-secret   # Must match client salt
```

### Middleware Registration

```php
// app/Http/Kernel.php
protected $middlewareGroups = [
    'api' => [
        \App\Http\Middleware\ValidateIdempotencyKey::class,
        // ... other middleware
    ],
];
```

## Implementation Details

### Key Generation Logic

```php
private function generateIdempotencyKey(Request $request, string $userToken): string
{
    $salt = config('app.idempotency_salt');
    
    // Normalize request data
    $requestData = [
        'method' => $request->method(),
        'path' => $request->path(),
        'body' => $request->except(['_token', 'timestamp']),
    ];
    
    // Sort body keys for consistency
    ksort($requestData['body']);
    
    $payload = json_encode([
        'token' => $userToken,
        'request' => $requestData,
        'salt' => $salt
    ]);
    
    return hash('sha256', $payload);
}
```

### Cache Structure

```
Key: idempotency:{sha256_hash}
TTL: 86400 seconds (24 hours)
Value: {
    "body": {original response},
    "status": 200,
    "timestamp": "2025-11-09T10:30:00Z"
}
```

### Response Headers

When a cached response is returned:

```http
HTTP/1.1 200 OK
X-Idempotency-Replay: true
X-Original-Request-Time: 2025-11-09T10:30:00Z
```

## Client Implementation Examples

See [IDEMPOTENCY_CLIENT_EXAMPLES.md](./IDEMPOTENCY_CLIENT_EXAMPLES.md) for:
- JavaScript/TypeScript
- Python
- PHP
- Swift (iOS)
- Kotlin (Android)
- React hooks
- cURL scripts

## Security Considerations

### 1. Salt Management

**DO:**
- ✅ Store salt in environment variables
- ✅ Use different salts per environment (dev/staging/prod)
- ✅ Rotate salt periodically (with migration period)
- ✅ Keep salt secret (never in client code)

**DON'T:**
- ❌ Hardcode salt in source code
- ❌ Share salt across multiple applications
- ❌ Use short or predictable salts

### 2. Token Security

- User tokens should be:
  - Unique per user
  - Long-lived (session duration)
  - Revocable
  - Transmitted over HTTPS only

### 3. Request Normalization

Always exclude volatile fields from hash computation:
```php
$request->except(['_token', 'timestamp', 'nonce'])
```

### 4. Replay Attack Mitigation

- Keys expire after 24 hours (TTL)
- Keys tied to specific user token
- Token can be revoked/invalidated
- HTTPS prevents token interception

## Testing

### Test Idempotency with Same Token

```bash
# First request - creates order
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: test-user-123" \
  -H "Content-Type: application/json" \
  -d '{"user_id": 1, "items": [{"product_id": 1, "quantity": 2}]}'

# Second request - same token, same body = returns cached response
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: test-user-123" \
  -H "Content-Type: application/json" \
  -d '{"user_id": 1, "items": [{"product_id": 1, "quantity": 2}]}'
# Response includes: X-Idempotency-Replay: true

# Third request - same token, DIFFERENT body = new order
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: test-user-123" \
  -H "Content-Type: application/json" \
  -d '{"user_id": 1, "items": [{"product_id": 2, "quantity": 1}]}'
# New hash generated, new order created
```

### Test Different Users

```bash
# User A
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: user-a-token" \
  -d '{"user_id": 1, "items": [...]}'

# User B - same body, different token = different hash
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: user-b-token" \
  -d '{"user_id": 2, "items": [...]}'
# Creates separate order (different idempotency key)
```

### Test Key Expiration

```bash
# Create order
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: test-user" \
  -d '{"user_id": 1, "items": [...]}'

# Wait 24+ hours...

# Same request after TTL expiry
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: test-user" \
  -d '{"user_id": 1, "items": [...]}'
# Creates new order (cache expired)
```

## Migration from UUID Approach

If migrating from random UUID idempotency:

### Phase 1: Support Both (2 weeks)
```php
// Middleware accepts both User-Token and Idempotency-Key
$idempotencyKey = $request->header('Idempotency-Key') 
    ?? $this->generateFromToken($request->header('User-Token'));
```

### Phase 2: Encourage Token-Based (1 month)
- Update API documentation
- Send migration notices to API consumers
- Monitor usage metrics

### Phase 3: Deprecate UUID (3 months)
- Log warnings when UUID keys used
- Prepare clients for cutover

### Phase 4: Enforce Token-Based
```php
// Require User-Token header
if (!$request->header('User-Token')) {
    return response()->json(['error' => 'User-Token required'], 400);
}
```

## Troubleshooting

### Issue: Different keys for identical requests

**Cause:** JSON key ordering inconsistency

**Solution:** Always sort keys before hashing
```javascript
Object.keys(body).sort().reduce(...)
```

### Issue: Keys don't match between client/server

**Cause:** Salt mismatch or JSON formatting differences

**Solution:**
- Verify salt matches exactly
- Use compact JSON (no spaces): `JSON.stringify({}, null, 0)`
- Check character encoding (UTF-8)

### Issue: Cached responses never expire

**Cause:** TTL not set correctly

**Solution:**
```php
Redis::setex($cacheKey, $ttl, $value); // Not set()
```

## Performance Considerations

- **Hash computation**: ~0.5ms per request (negligible)
- **Redis lookup**: ~1-2ms (very fast)
- **Cache hit ratio**: Expect 5-15% in production
- **Memory usage**: ~2KB per cached response

## Monitoring

Track these metrics:

```php
// Log idempotency hits
if ($cachedResponse) {
    Log::info('Idempotency cache hit', [
        'key' => $idempotencyKey,
        'user_token' => $userToken,
        'path' => $request->path(),
        'age_seconds' => time() - strtotime($response['timestamp'])
    ]);
}
```

Recommended dashboards:
- Idempotency hit rate by endpoint
- Cache hit age distribution
- Top users with retries
- Failed hash validations

## References

- [RFC 7231 - Idempotent Methods](https://tools.ietf.org/html/rfc7231#section-4.2.2)
- [Stripe's Idempotency Guide](https://stripe.com/docs/api/idempotent_requests)
- [AWS API Gateway Idempotency](https://docs.aws.amazon.com/apigateway/latest/developerguide/api-gateway-idempotency.html)
