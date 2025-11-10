# Secure Token-Based Idempotency - Implementation Guide

## Security Model

Your company's approach ensures **maximum security** by:
1. Each user has a **unique secret token** stored in the database
2. Client computes hash using their secret token + request data
3. Server validates by re-computing hash using token from database
4. Only requests with matching hashes are processed

## Algorithm

```
Client Side:
idempotencyKey = SHA-256(secretToken + requestMethod + requestPath + requestBody)

Server Side:
1. Extract user_id from request header
2. Fetch user's secret_token from database
3. Re-compute: expectedHash = SHA-256(secretToken + requestMethod + requestPath + requestBody)
4. Validate: clientHash === expectedHash
5. If valid, use hash as idempotency key
```

## Database Schema

```sql
ALTER TABLE users ADD COLUMN secret_token VARCHAR(255);
CREATE INDEX idx_users_secret_token ON users(secret_token);
```

Each user record contains:
```
id: 1
name: "John Doe"
email: "john@example.com"
secret_token: "a1b2c3d4e5f6..." (64 characters, unique)
```

---

## Client Implementation

### JavaScript/TypeScript

```typescript
import crypto from 'crypto';

interface RequestConfig {
  userId: number;
  secretToken: string; // Stored securely on client (keychain, secure storage)
  method: string;
  path: string;
  body: Record<string, any>;
}

function generateIdempotencyKey(config: RequestConfig): string {
  // Sort body keys for consistent hashing
  const sortedBody = Object.keys(config.body)
    .sort()
    .reduce((acc, key) => {
      acc[key] = config.body[key];
      return acc;
    }, {} as Record<string, any>);

  const payload = JSON.stringify({
    token: config.secretToken,
    request: {
      method: config.method.toUpperCase(),
      path: config.path,
      body: sortedBody
    }
  });

  return crypto.createHash('sha256').update(payload).digest('hex');
}

// Usage
const userId = 1;
const secretToken = 'test-secret-token-12345'; // From secure storage

const requestBody = {
  user_id: 1,
  items: [{ product_id: 1, quantity: 2 }]
};

const idempotencyKey = generateIdempotencyKey({
  userId,
  secretToken,
  method: 'POST',
  path: 'api/v1/orders',
  body: requestBody
});

fetch('http://localhost:8000/api/v1/orders', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-User-Id': userId.toString(),
    'Idempotency-Key': idempotencyKey
  },
  body: JSON.stringify(requestBody)
});
```

### React Hook

```typescript
import { useState, useCallback } from 'react';
import crypto from 'crypto';

interface UseIdempotentRequestConfig {
  userId: number;
  secretToken: string;
}

function useIdempotentRequest({ userId, secretToken }: UseIdempotentRequestConfig) {
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<Error | null>(null);

  const generateKey = useCallback((method: string, path: string, body: any) => {
    const sortedBody = Object.keys(body).sort().reduce((acc, key) => {
      acc[key] = body[key];
      return acc;
    }, {} as any);

    const payload = JSON.stringify({
      token: secretToken,
      request: {
        method: method.toUpperCase(),
        path,
        body: sortedBody
      }
    });

    return crypto.createHash('sha256').update(payload).digest('hex');
  }, [secretToken]);

  const makeRequest = useCallback(async (url: string, options: RequestInit) => {
    setLoading(true);
    setError(null);

    try {
      const path = new URL(url).pathname.replace(/^\//, '');
      const body = JSON.parse(options.body as string);
      const idempotencyKey = generateKey(options.method || 'POST', path, body);

      const response = await fetch(url, {
        ...options,
        headers: {
          ...options.headers,
          'X-User-Id': userId.toString(),
          'Idempotency-Key': idempotencyKey
        }
      });

      if (!response.ok) {
        const errorData = await response.json();
        throw new Error(errorData.message || 'Request failed');
      }

      return await response.json();
    } catch (err) {
      setError(err as Error);
      throw err;
    } finally {
      setLoading(false);
    }
  }, [userId, generateKey]);

  return { makeRequest, loading, error };
}

// Usage in component
function CheckoutButton() {
  const userId = 1;
  const secretToken = localStorage.getItem('user_secret_token')!;
  
  const { makeRequest, loading, error } = useIdempotentRequest({ userId, secretToken });

  const handleCheckout = async () => {
    try {
      const result = await makeRequest('http://localhost:8000/api/v1/orders', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          user_id: userId,
          items: [{ product_id: 1, quantity: 2 }]
        })
      });
      console.log('Order created:', result);
    } catch (err) {
      console.error('Checkout failed:', err);
    }
  };

  return (
    <button onClick={handleCheckout} disabled={loading}>
      {loading ? 'Processing...' : 'Place Order'}
    </button>
  );
}
```

---

### Python

```python
import hashlib
import json
import requests
from typing import Dict, Any

class SecureIdempotentClient:
    def __init__(self, user_id: int, secret_token: str, base_url: str):
        self.user_id = user_id
        self.secret_token = secret_token
        self.base_url = base_url.rstrip('/')
    
    def generate_idempotency_key(
        self,
        method: str,
        path: str,
        body: Dict[str, Any]
    ) -> str:
        """Generate idempotency key using secret token."""
        # Sort body keys for consistent hashing
        sorted_body = {k: body[k] for k in sorted(body.keys())}
        
        payload = json.dumps({
            'token': self.secret_token,
            'request': {
                'method': method.upper(),
                'path': path,
                'body': sorted_body
            }
        }, separators=(',', ':'))
        
        return hashlib.sha256(payload.encode('utf-8')).hexdigest()
    
    def post(self, endpoint: str, data: Dict[str, Any]) -> Dict[str, Any]:
        """Make a secure idempotent POST request."""
        from urllib.parse import urlparse
        path = urlparse(endpoint).path.lstrip('/')
        
        idempotency_key = self.generate_idempotency_key('POST', path, data)
        
        response = requests.post(
            f'{self.base_url}{endpoint}',
            headers={
                'Content-Type': 'application/json',
                'X-User-Id': str(self.user_id),
                'Idempotency-Key': idempotency_key
            },
            json=data
        )
        response.raise_for_status()
        return response.json()

# Usage
client = SecureIdempotentClient(
    user_id=1,
    secret_token='test-secret-token-12345',
    base_url='http://localhost:8000'
)

order = client.post('/api/v1/orders', {
    'user_id': 1,
    'items': [{'product_id': 1, 'quantity': 2}]
})
print(order)
```

---

### PHP Client SDK

```php
<?php

class SecureIdempotentApiClient
{
    private int $userId;
    private string $secretToken;
    private string $baseUrl;

    public function __construct(int $userId, string $secretToken, string $baseUrl)
    {
        $this->userId = $userId;
        $this->secretToken = $secretToken;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function generateIdempotencyKey(string $method, string $path, array $body): string
    {
        // Sort body keys for consistent hashing
        ksort($body);

        $payload = json_encode([
            'token' => $this->secretToken,
            'request' => [
                'method' => strtoupper($method),
                'path' => $path,
                'body' => $body
            ]
        ]);

        return hash('sha256', $payload);
    }

    public function post(string $endpoint, array $data): array
    {
        $parsedUrl = parse_url($endpoint);
        $path = ltrim($parsedUrl['path'] ?? $endpoint, '/');
        
        $idempotencyKey = $this->generateIdempotencyKey('POST', $path, $data);

        $ch = curl_init($this->baseUrl . $endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-User-Id: ' . $this->userId,
                'Idempotency-Key: ' . $idempotencyKey
            ]
        ]);

        $response = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($statusCode !== 200 && $statusCode !== 201) {
            throw new Exception("Request failed with status $statusCode: $response");
        }

        return json_decode($response, true);
    }
}

// Usage
$client = new SecureIdempotentApiClient(
    userId: 1,
    secretToken: 'test-secret-token-12345',
    baseUrl: 'http://localhost:8000'
);

$order = $client->post('/api/v1/orders', [
    'user_id' => 1,
    'items' => [
        ['product_id' => 1, 'quantity' => 2]
    ]
]);

print_r($order);
```

---

### cURL Testing

```bash
#!/bin/bash

# Configuration
USER_ID=1
SECRET_TOKEN="test-secret-token-12345"
METHOD="POST"
PATH="api/v1/orders"

# Request body (keys must be sorted!)
REQUEST_BODY='{"items":[{"product_id":1,"quantity":2}],"user_id":1}'

# Generate idempotency key
PAYLOAD=$(cat <<EOF
{"token":"${SECRET_TOKEN}","request":{"method":"${METHOD}","path":"${PATH}","body":${REQUEST_BODY}}}
EOF
)

IDEMPOTENCY_KEY=$(echo -n "$PAYLOAD" | openssl dgst -sha256 -hex | awk '{print $2}')

echo "User ID: $USER_ID"
echo "Generated Idempotency Key: $IDEMPOTENCY_KEY"
echo ""

# Make request
curl -X POST http://localhost:8000/api/v1/orders \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $IDEMPOTENCY_KEY" \
  -d "$REQUEST_BODY"
```

---

### Swift (iOS)

```swift
import Foundation
import CryptoKit

class SecureIdempotentAPIClient {
    private let userId: Int
    private let secretToken: String
    private let baseURL: URL
    
    init(userId: Int, secretToken: String, baseURL: URL) {
        self.userId = userId
        self.secretToken = secretToken
        self.baseURL = baseURL
    }
    
    func generateIdempotencyKey(method: String, path: String, body: [String: Any]) -> String {
        // Sort body keys
        let sortedBody = body.sorted { $0.key < $1.key }
            .reduce(into: [:]) { $0[$1.key] = $1.value }
        
        let payload: [String: Any] = [
            "token": secretToken,
            "request": [
                "method": method.uppercased(),
                "path": path,
                "body": sortedBody
            ]
        ]
        
        let jsonData = try! JSONSerialization.data(withJSONObject: payload)
        let hash = SHA256.hash(data: jsonData)
        return hash.compactMap { String(format: "%02x", $0) }.joined()
    }
    
    func createOrder(orderData: [String: Any]) async throws -> [String: Any] {
        let path = "api/v1/orders"
        let idempotencyKey = generateIdempotencyKey(
            method: "POST",
            path: path,
            body: orderData
        )
        
        var request = URLRequest(url: baseURL.appendingPathComponent(path))
        request.httpMethod = "POST"
        request.setValue("application/json", forHTTPHeaderField: "Content-Type")
        request.setValue(String(userId), forHTTPHeaderField: "X-User-Id")
        request.setValue(idempotencyKey, forHTTPHeaderField: "Idempotency-Key")
        request.httpBody = try JSONSerialization.data(withJSONObject: orderData)
        
        let (data, _) = try await URLSession.shared.data(for: request)
        return try JSONSerialization.jsonObject(with: data) as! [String: Any]
    }
}

// Usage
let client = SecureIdempotentAPIClient(
    userId: 1,
    secretToken: "test-secret-token-12345",
    baseURL: URL(string: "http://localhost:8000")!
)

Task {
    let order = try await client.createOrder(orderData: [
        "user_id": 1,
        "items": [["product_id": 1, "quantity": 2]]
    ])
    print(order)
}
```

---

## Security Best Practices

### 1. **Secret Token Storage**

**Mobile Apps:**
```swift
// iOS - Keychain
let keychain = KeychainSwift()
keychain.set(secretToken, forKey: "user_secret_token")
```

```kotlin
// Android - EncryptedSharedPreferences
val prefs = EncryptedSharedPreferences.create(...)
prefs.edit().putString("user_secret_token", secretToken).apply()
```

**Web Apps:**
```javascript
// Store in HttpOnly cookie (set by server)
// OR secure localStorage with encryption
const encryptedToken = CryptoJS.AES.encrypt(secretToken, userPassword);
localStorage.setItem('secret_token', encryptedToken.toString());
```

### 2. **Token Rotation**

Rotate tokens periodically:
```sql
UPDATE users 
SET secret_token = SHA2(CONCAT(UUID(), NOW()), 256)
WHERE id = ?;
```

### 3. **HTTPS Only**

```javascript
if (window.location.protocol !== 'https:') {
  throw new Error('Secure connection required');
}
```

### 4. **Token Revocation**

On logout or security breach:
```sql
UPDATE users SET secret_token = NULL WHERE id = ?;
```

---

## Testing

### Test Script

```bash
#!/bin/bash

USER_ID=1
SECRET_TOKEN="test-secret-token-12345"
BASE_URL="http://localhost:8000/api/v1"

generate_key() {
    local method=$1
    local path=$2
    local body=$3
    
    local payload=$(cat <<EOF
{"token":"${SECRET_TOKEN}","request":{"method":"${method}","path":"${path}","body":${body}}}
EOF
)
    echo -n "$payload" | openssl dgst -sha256 -hex | awk '{print $2}'
}

# Test 1: Create order
echo "Test 1: Create Order"
BODY='{"items":[{"product_id":1,"quantity":2}],"user_id":1}'
KEY=$(generate_key "POST" "api/v1/orders" "$BODY")

curl -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $KEY" \
  -d "$BODY"

# Test 2: Duplicate request (should return cached)
echo -e "\n\nTest 2: Duplicate Request"
curl -i -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $KEY" \
  -d "$BODY" | grep -E "(HTTP|X-Idempotency)"

# Test 3: Invalid hash (should fail)
echo -e "\n\nTest 3: Invalid Hash"
curl -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: invalid-hash-12345" \
  -d "$BODY"
```

---

## Troubleshooting

### Error: "Invalid idempotency key"

**Cause:** Client hash doesn't match server hash

**Solutions:**
1. Verify secret token is correct
2. Check JSON key sorting
3. Ensure method/path match exactly
4. Validate UTF-8 encoding

### Error: "Missing secret token"

**Cause:** User doesn't have secret_token in database

**Solution:**
```sql
UPDATE users 
SET secret_token = SHA2(UUID(), 256) 
WHERE secret_token IS NULL;
```

### Keys don't match between retries

**Cause:** Request body changing (timestamp, nonce, etc.)

**Solution:** Exclude volatile fields before hashing:
```javascript
const { timestamp, _token, ...stableBody } = requestBody;
const key = generateKey(method, path, stableBody);
```

---

## Benefits of This Approach

✅ **Maximum Security**: Server validates every request using database token  
✅ **No Shared Secrets**: Each user has unique token  
✅ **Audit Trail**: Can trace which user made which request  
✅ **Revocable**: Can invalidate user's token instantly  
✅ **No Salt Management**: No shared salt to protect  
✅ **User Isolation**: Users can't forge requests for other users  

---

## Migration from UUID or Salt-Based

If migrating from previous approach:

1. **Add secret_token column** to users table
2. **Generate tokens** for existing users
3. **Update middleware** to validate against database
4. **Update client SDKs** with new algorithm
5. **Test thoroughly** with known tokens
6. **Roll out gradually** with feature flags
