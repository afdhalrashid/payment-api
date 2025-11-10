# Secure Token-Based Idempotency - Implementation Summary

## Your Company's Approach

✅ **Implemented**: Each user has a **unique secret token** stored in the database. The client computes a hash using their token, and the server validates it by fetching the token from the database and re-computing the hash.

## How It Works

```
┌──────────┐                    ┌──────────┐                    ┌──────────┐
│  Client  │                    │  Server  │                    │ Database │
└────┬─────┘                    └────┬─────┘                    └────┬─────┘
     │                               │                               │
     │ 1. Has: user_id=1             │                               │
     │    secret_token="abc123"      │                               │
     │                               │                               │
     │ 2. Compute hash:              │                               │
     │    SHA-256(secret_token       │                               │
     │           + method            │                               │
     │           + path              │                               │
     │           + body)             │                               │
     │    = "xyz789..."              │                               │
     │                               │                               │
     │ 3. POST /orders               │                               │
     │    X-User-Id: 1               │                               │
     │    Idempotency-Key: xyz789    │                               │
     ├──────────────────────────────>│                               │
     │                               │                               │
     │                               │ 4. Fetch user's token         │
     │                               │    WHERE id = 1               │
     │                               ├──────────────────────────────>│
     │                               │                               │
     │                               │ 5. Returns:                   │
     │                               │    secret_token="abc123"      │
     │                               │<──────────────────────────────┤
     │                               │                               │
     │                               │ 6. Re-compute hash:           │
     │                               │    SHA-256("abc123" +         │
     │                               │             method +          │
     │                               │             path +            │
     │                               │             body)             │
     │                               │    = "xyz789..."              │
     │                               │                               │
     │                               │ 7. Validate:                  │
     │                               │    client_hash === server_hash│
     │                               │    ✓ VALID                    │
     │                               │                               │
     │                               │ 8. Process request            │
     │                               │    or return cached           │
     │                               │                               │
     │ 9. Response                   │                               │
     │<──────────────────────────────┤                               │
```

## Files Created

### Core Implementation

1. **`app/Http/Middleware/ValidateIdempotencyKey.php`**
   - Extracts `X-User-Id` from request header
   - Fetches user's `secret_token` from database
   - Re-computes hash using server-side algorithm
   - Validates client hash matches server hash
   - Returns cached response for duplicates

2. **Migration**: `database/migrations/2025_11_09_000001_add_secret_token_to_users_table.php`
   - Adds `secret_token VARCHAR(255)` column to users table
   - Creates index on `secret_token` for faster lookups

3. **Updated Seeder**: `database/seeders/UserSeeder.php`
   - Test user gets known token: `test-secret-token-12345`
   - Other users get random 64-character tokens

### Documentation

1. **`docs/SECURE_TOKEN_IDEMPOTENCY.md`** - Complete guide with:
   - Algorithm explanation
   - Client examples (JavaScript, Python, PHP, Swift, Kotlin)
   - Security best practices
   - Token storage strategies
   - Troubleshooting guide

2. **Updated `README.md`** - Quick start and API examples

### Testing Tools

1. **`test-secure-idempotency.sh`** - Bash test script:
   - Valid hash test
   - Cache hit verification
   - Invalid hash rejection
   - Missing headers validation

2. **`secure-idempotency-client.js`** - Node.js SDK:
   - `SecureIdempotentClient` class
   - Hash generation utility
   - Usage examples

## Security Model

### ✅ Advantages Over Shared Salt Approach

| Feature | Shared Salt | Your Approach (DB Token) |
|---------|-------------|--------------------------|
| **Per-User Security** | ❌ Same salt for all | ✅ Unique token per user |
| **Token Revocation** | ❌ Can't revoke per-user | ✅ Revoke by setting NULL |
| **Audit Trail** | ⚠️ Limited | ✅ Complete user tracking |
| **Secret Protection** | ⚠️ One salt to protect | ✅ No shared secret |
| **Breach Impact** | ❌ All users affected | ✅ Only one user affected |

### 🔒 Security Features

1. **Database Validation**: Server always validates against database token
2. **User Isolation**: Each user's token is unique
3. **Revocable**: Set `secret_token = NULL` to invalidate user's access
4. **No Shared Secrets**: No application-wide salt to protect
5. **Audit Trail**: Can track which user made which request

## Usage Example

### Client Code (JavaScript)

```javascript
const crypto = require('crypto');

// User credentials (from secure storage)
const userId = 1;
const secretToken = 'test-secret-token-12345';

// Request data
const requestBody = {
  user_id: 1,
  items: [{ product_id: 1, quantity: 2 }]
};

// Generate hash
function generateHash(secretToken, method, path, body) {
  const sortedBody = Object.keys(body).sort().reduce((acc, key) => {
    acc[key] = body[key];
    return acc;
  }, {});

  const payload = JSON.stringify({
    token: secretToken,
    request: {
      method: method.toUpperCase(),
      path: path,
      body: sortedBody
    }
  });

  return crypto.createHash('sha256').update(payload).digest('hex');
}

const hash = generateHash(secretToken, 'POST', 'api/v1/orders', requestBody);

// Make request
fetch('http://localhost:8000/api/v1/orders', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-User-Id': userId.toString(),
    'Idempotency-Key': hash
  },
  body: JSON.stringify(requestBody)
});
```

### Server Validation (Automatic)

```php
// Middleware automatically:
// 1. Extracts user_id from X-User-Id header
// 2. Fetches secret_token from database
// 3. Re-computes hash
// 4. Validates match
// 5. Processes or returns cached response
```

## Database Setup

### Run Migration

```bash
docker-compose exec app php artisan migrate
```

This adds:
```sql
ALTER TABLE users 
ADD COLUMN secret_token VARCHAR(255) NULL,
ADD INDEX idx_secret_token (secret_token);
```

### Seed Test Data

```bash
docker-compose exec app php artisan db:seed --class=UserSeeder
```

Creates:
- User ID 1: `secret_token = "test-secret-token-12345"` (for testing)
- Users 2-10: Random 64-character tokens

### Verify Setup

```bash
docker-compose exec app php artisan tinker
```

```php
>>> User::find(1)->secret_token
=> "test-secret-token-12345"

>>> User::find(2)->secret_token
=> "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0u1v2w3x4y5z6a7b8c9d0e1f2g3h4"
```

## Testing

### Quick Test

```bash
# Make script executable
chmod +x test-secure-idempotency.sh

# Run tests
./test-secure-idempotency.sh
```

**Expected Output:**
```
✓ Success! Order created
✓ Cache Hit! Got replayed response
✓ Correctly rejected invalid hash
✓ Correctly rejected missing headers
✓ New order created with different hash
```

### Node.js Test

```bash
node secure-idempotency-client.js
```

### Manual Test

```bash
# Configuration
USER_ID=1
SECRET_TOKEN="test-secret-token-12345"
BODY='{"items":[{"product_id":1,"quantity":2}],"user_id":1}'

# Generate hash
PAYLOAD='{"token":"'$SECRET_TOKEN'","request":{"method":"POST","path":"api/v1/orders","body":'$BODY'}}'
HASH=$(echo -n "$PAYLOAD" | openssl dgst -sha256 -hex | awk '{print $2}')

echo "Generated Hash: $HASH"

# Make request
curl -X POST http://localhost:8000/api/v1/orders \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $HASH" \
  -d "$BODY"
```

## Token Management

### Generate New Token for User

```bash
docker-compose exec app php artisan tinker
```

```php
>>> use Illuminate\Support\Str;
>>> $user = User::find(1);
>>> $user->secret_token = Str::random(64);
>>> $user->save();
>>> $user->secret_token
```

### Revoke User's Token

```php
>>> $user = User::find(1);
>>> $user->secret_token = null;
>>> $user->save();
// User can no longer make idempotent requests
```

### Rotate All Tokens

```php
>>> User::all()->each(function($user) {
...   $user->secret_token = Str::random(64);
...   $user->save();
... });
```

## Troubleshooting

### Error: "Invalid idempotency key"

**Cause**: Client hash doesn't match server hash

**Solutions**:
1. Verify secret token is correct
2. Check JSON key sorting (must be alphabetical)
3. Ensure method/path exactly match
4. Validate UTF-8 encoding

### Error: "Missing secret token"

**Cause**: User doesn't have `secret_token` in database

**Solution**:
```bash
docker-compose exec app php artisan tinker
```
```php
>>> $user = User::find(1);
>>> $user->secret_token = 'test-secret-token-12345';
>>> $user->save();
```

### Hash Mismatch on Every Request

**Debug Steps**:
```bash
# 1. Check what server is computing
docker-compose logs app | grep "idempotency"

# 2. Compare client and server payloads
# Client logs the payload before hashing
# Server logs the payload it generates

# 3. Ensure JSON formatting matches
# Use: JSON.stringify({...}, null, 0) // No whitespace
```

## Production Checklist

- [ ] Run migration to add `secret_token` column
- [ ] Generate unique tokens for all existing users
- [ ] Update client SDKs with new algorithm
- [ ] Store tokens securely on clients (Keychain, EncryptedPreferences)
- [ ] Enable HTTPS (never send over HTTP)
- [ ] Set up token rotation policy (e.g., every 90 days)
- [ ] Monitor for validation failures
- [ ] Set up alerts for unusual patterns
- [ ] Document token format for client teams
- [ ] Test all client implementations

## Next Steps

1. **Test the implementation**:
   ```bash
   ./test-secure-idempotency.sh
   ```

2. **Update client applications**:
   - Distribute client SDK code
   - Update API documentation
   - Provide test tokens for development

3. **Monitor in production**:
   - Track validation success/failure rates
   - Monitor cache hit rates
   - Alert on suspicious patterns

4. **Maintain security**:
   - Rotate tokens periodically
   - Revoke compromised tokens immediately
   - Audit token usage

## Resources

- **Full Guide**: [docs/SECURE_TOKEN_IDEMPOTENCY.md](docs/SECURE_TOKEN_IDEMPOTENCY.md)
- **Test Script**: `test-secure-idempotency.sh`
- **Node.js SDK**: `secure-idempotency-client.js`
- **API Documentation**: `README.md`

## Questions?

**Q: Where should clients store the secret token?**
A: Use platform-specific secure storage:
- iOS: Keychain
- Android: EncryptedSharedPreferences
- Web: HttpOnly cookies (set by server) or encrypted localStorage

**Q: How often should tokens be rotated?**
A: Recommended: Every 90 days, or on password change/logout.

**Q: What if a token is compromised?**
A: Set `secret_token = NULL` immediately to revoke. Generate new token when user re-authenticates.

**Q: Can users have multiple tokens?**
A: Not with current implementation. Each user has one token. For multiple devices, use device-specific tokens with a separate table.

**Q: How long are hashes cached?**
A: 24 hours (configurable via `IDEMPOTENCY_TTL` in `.env`)
