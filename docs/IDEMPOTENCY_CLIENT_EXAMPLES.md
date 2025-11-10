# Idempotency Key Generation - Client Examples

This document shows how to generate idempotency keys using your company's token-based approach.

## Algorithm

```
idempotencyKey = SHA-256(userToken + requestMethod + requestPath + requestBody + salt)
```

## Prerequisites

1. Each user has a unique **User Token** (provided by your auth system)
2. Your company provides a shared **Salt** (secret key)
3. Request data must be normalized (sorted keys) for consistent hashing

---

## JavaScript/TypeScript Example

```typescript
import crypto from 'crypto';

interface RequestData {
  method: string;
  path: string;
  body: Record<string, any>;
}

function generateIdempotencyKey(
  userToken: string,
  requestData: RequestData,
  salt: string
): string {
  // Normalize body by sorting keys
  const sortedBody = Object.keys(requestData.body)
    .sort()
    .reduce((acc, key) => {
      acc[key] = requestData.body[key];
      return acc;
    }, {} as Record<string, any>);

  const payload = JSON.stringify({
    token: userToken,
    request: {
      method: requestData.method,
      path: requestData.path,
      body: sortedBody
    },
    salt: salt
  });

  return crypto.createHash('sha256').update(payload).digest('hex');
}

// Usage Example
const userToken = 'user-abc-123-xyz'; // From your auth system
const salt = 'your-company-secret-salt'; // Provided by backend team

const requestData = {
  method: 'POST',
  path: 'api/v1/orders',
  body: {
    user_id: 1,
    items: [
      { product_id: 1, quantity: 2 }
    ]
  }
};

const idempotencyKey = generateIdempotencyKey(userToken, requestData, salt);

// Make API request
fetch('http://localhost:8000/api/v1/orders', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'User-Token': userToken,
    'Idempotency-Key': idempotencyKey
  },
  body: JSON.stringify(requestData.body)
});
```

---

## React Hook Example

```typescript
import { useState } from 'react';
import crypto from 'crypto';

const SALT = 'your-company-secret-salt';

function useIdempotentRequest(userToken: string) {
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<Error | null>(null);

  const generateKey = (method: string, path: string, body: any) => {
    const sortedBody = Object.keys(body).sort().reduce((acc, key) => {
      acc[key] = body[key];
      return acc;
    }, {} as any);

    const payload = JSON.stringify({
      token: userToken,
      request: { method, path, body: sortedBody },
      salt: SALT
    });

    return crypto.createHash('sha256').update(payload).digest('hex');
  };

  const makeRequest = async (url: string, options: RequestInit) => {
    setLoading(true);
    setError(null);

    try {
      const path = new URL(url).pathname;
      const body = JSON.parse(options.body as string);
      const idempotencyKey = generateKey(options.method || 'POST', path, body);

      const response = await fetch(url, {
        ...options,
        headers: {
          ...options.headers,
          'User-Token': userToken,
          'Idempotency-Key': idempotencyKey
        }
      });

      const data = await response.json();
      return data;
    } catch (err) {
      setError(err as Error);
      throw err;
    } finally {
      setLoading(false);
    }
  };

  return { makeRequest, loading, error };
}

// Usage in component
function CheckoutButton({ userToken, orderData }) {
  const { makeRequest, loading } = useIdempotentRequest(userToken);

  const handleCheckout = async () => {
    const result = await makeRequest('http://localhost:8000/api/v1/orders', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(orderData)
    });
    console.log('Order created:', result);
  };

  return <button onClick={handleCheckout} disabled={loading}>
    {loading ? 'Processing...' : 'Place Order'}
  </button>;
}
```

---

## Python Example

```python
import hashlib
import json
import requests
from typing import Dict, Any

def generate_idempotency_key(
    user_token: str,
    method: str,
    path: str,
    body: Dict[str, Any],
    salt: str
) -> str:
    """Generate idempotency key using company's token-based approach."""
    
    # Sort body keys for consistent hashing
    sorted_body = {k: body[k] for k in sorted(body.keys())}
    
    payload = json.dumps({
        'token': user_token,
        'request': {
            'method': method,
            'path': path,
            'body': sorted_body
        },
        'salt': salt
    }, separators=(',', ':'))  # Compact JSON, no spaces
    
    return hashlib.sha256(payload.encode('utf-8')).hexdigest()


# Usage Example
USER_TOKEN = 'user-abc-123-xyz'
SALT = 'your-company-secret-salt'

request_data = {
    'user_id': 1,
    'items': [
        {'product_id': 1, 'quantity': 2}
    ]
}

idempotency_key = generate_idempotency_key(
    user_token=USER_TOKEN,
    method='POST',
    path='api/v1/orders',
    body=request_data,
    salt=SALT
)

response = requests.post(
    'http://localhost:8000/api/v1/orders',
    headers={
        'Content-Type': 'application/json',
        'User-Token': USER_TOKEN,
        'Idempotency-Key': idempotency_key
    },
    json=request_data
)

print(response.json())
```

---

## PHP Example (Client SDK)

```php
<?php

class IdempotentApiClient
{
    private string $userToken;
    private string $salt;
    private string $baseUrl;

    public function __construct(string $userToken, string $salt, string $baseUrl)
    {
        $this->userToken = $userToken;
        $this->salt = $salt;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function generateIdempotencyKey(string $method, string $path, array $body): string
    {
        // Sort body keys for consistent hashing
        ksort($body);

        $payload = json_encode([
            'token' => $this->userToken,
            'request' => [
                'method' => strtoupper($method),
                'path' => $path,
                'body' => $body
            ],
            'salt' => $this->salt
        ]);

        return hash('sha256', $payload);
    }

    public function post(string $endpoint, array $data): array
    {
        $path = parse_url($endpoint, PHP_URL_PATH);
        $idempotencyKey = $this->generateIdempotencyKey('POST', $path, $data);

        $ch = curl_init($this->baseUrl . $endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'User-Token: ' . $this->userToken,
                'Idempotency-Key: ' . $idempotencyKey
            ]
        ]);

        $response = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return json_decode($response, true);
    }
}

// Usage
$client = new IdempotentApiClient(
    userToken: 'user-abc-123-xyz',
    salt: 'your-company-secret-salt',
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

## cURL Example (Testing)

```bash
#!/bin/bash

# Configuration
USER_TOKEN="user-abc-123-xyz"
SALT="your-company-secret-salt"
METHOD="POST"
PATH="api/v1/orders"

# Request body
REQUEST_BODY='{"items":[{"product_id":1,"quantity":2}],"user_id":1}'

# Generate idempotency key
# Note: Body keys must be sorted alphabetically
PAYLOAD=$(cat <<EOF
{"token":"${USER_TOKEN}","request":{"method":"${METHOD}","path":"${PATH}","body":${REQUEST_BODY}},"salt":"${SALT}"}
EOF
)

IDEMPOTENCY_KEY=$(echo -n "$PAYLOAD" | openssl dgst -sha256 -hex | awk '{print $2}')

echo "Generated Idempotency Key: $IDEMPOTENCY_KEY"

# Make request
curl -X POST http://localhost:8000/api/v1/orders \
  -H "Content-Type: application/json" \
  -H "User-Token: $USER_TOKEN" \
  -H "Idempotency-Key: $IDEMPOTENCY_KEY" \
  -d "$REQUEST_BODY"
```

---

## Mobile SDK Examples

### Swift (iOS)

```swift
import Foundation
import CryptoKit

class IdempotentAPIClient {
    private let userToken: String
    private let salt: String
    private let baseURL: URL
    
    init(userToken: String, salt: String, baseURL: URL) {
        self.userToken = userToken
        self.salt = salt
        self.baseURL = baseURL
    }
    
    func generateIdempotencyKey(method: String, path: String, body: [String: Any]) -> String {
        // Sort body keys
        let sortedBody = body.sorted { $0.key < $1.key }
            .reduce(into: [:]) { $0[$1.key] = $1.value }
        
        let payload: [String: Any] = [
            "token": userToken,
            "request": [
                "method": method,
                "path": path,
                "body": sortedBody
            ],
            "salt": salt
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
        request.setValue(userToken, forHTTPHeaderField: "User-Token")
        request.setValue(idempotencyKey, forHTTPHeaderField: "Idempotency-Key")
        request.httpBody = try JSONSerialization.data(withJSONObject: orderData)
        
        let (data, _) = try await URLSession.shared.data(for: request)
        return try JSONSerialization.jsonObject(with: data) as! [String: Any]
    }
}
```

### Kotlin (Android)

```kotlin
import java.security.MessageDigest
import org.json.JSONObject

class IdempotentApiClient(
    private val userToken: String,
    private val salt: String,
    private val baseUrl: String
) {
    fun generateIdempotencyKey(method: String, path: String, body: JSONObject): String {
        // Sort body keys
        val sortedBody = JSONObject()
        body.keys().asSequence().sorted().forEach { key ->
            sortedBody.put(key, body.get(key))
        }
        
        val payload = JSONObject().apply {
            put("token", userToken)
            put("request", JSONObject().apply {
                put("method", method)
                put("path", path)
                put("body", sortedBody)
            })
            put("salt", salt)
        }
        
        val bytes = payload.toString().toByteArray()
        val digest = MessageDigest.getInstance("SHA-256").digest(bytes)
        return digest.joinToString("") { "%02x".format(it) }
    }
    
    suspend fun createOrder(orderData: JSONObject): JSONObject {
        val path = "api/v1/orders"
        val idempotencyKey = generateIdempotencyKey("POST", path, orderData)
        
        // Use with your HTTP client (OkHttp, Retrofit, etc.)
        // ...
    }
}
```

---

## Testing Both Approaches

Your middleware supports **both** approaches:

### Option 1: Client generates key (more secure)
```bash
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: user-abc-123" \
  -H "Idempotency-Key: <computed-hash>" \
  -d '{"user_id":1,"items":[...]}'
```

### Option 2: Server generates key (easier for clients)
```bash
curl -X POST http://localhost:8000/api/v1/orders \
  -H "User-Token: user-abc-123" \
  -d '{"user_id":1,"items":[...]}'
# Server auto-generates key from token + request data
```

---

## Security Considerations

1. **Keep salt secret**: Never expose in client code (use environment variables)
2. **Use HTTPS**: Prevent token interception
3. **Token rotation**: Regularly rotate user tokens
4. **Key normalization**: Always sort JSON keys before hashing
5. **Exclude volatile fields**: Remove timestamps, _token, etc. from hash computation

---

## Benefits of This Approach

✅ **Deterministic**: Same request = same key (natural deduplication)  
✅ **Secure**: Requires valid user token + secret salt  
✅ **Auditable**: Can trace which user made which request  
✅ **No client storage**: Client doesn't need to store keys between retries  
✅ **Replay protection**: Keys tied to specific request content  
