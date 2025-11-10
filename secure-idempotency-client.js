/**
 * Secure Token-Based Idempotency Key Generator
 * 
 * Security Model:
 * 1. Each user has a unique secret token stored in database
 * 2. Client generates: hash = SHA-256(secretToken + requestData)
 * 3. Client sends: userId + hash
 * 4. Server fetches secretToken from database and validates hash
 * 
 * Usage:
 *   node secure-idempotency-client.js
 */

const crypto = require('crypto');

// Configuration (in production, these would come from secure storage)
const USER_ID = 1;
const SECRET_TOKEN = 'test-secret-token-12345'; // From database, stored securely on client
const BASE_URL = 'http://localhost:8000/api/v1';

/**
 * Generate idempotency key from secret token and request parameters
 */
function generateIdempotencyKey(secretToken, method, path, body) {
    // Normalize body by sorting keys
    const sortedBody = Object.keys(body)
        .sort()
        .reduce((acc, key) => {
            acc[key] = body[key];
            return acc;
        }, {});

    // Create payload matching server-side algorithm
    const payload = JSON.stringify({
        token: secretToken,
        request: {
            method: method.toUpperCase(),
            path: path,
            body: sortedBody
        }
    });

    // Generate SHA-256 hash
    return crypto.createHash('sha256').update(payload).digest('hex');
}

/**
 * Make a secure idempotent API request
 */
async function makeSecureRequest(userId, secretToken, endpoint, method, body) {
    const url = new URL(endpoint, BASE_URL);
    const path = url.pathname.replace(/^\//, ''); // Remove leading slash

    // Generate idempotency key using secret token
    const idempotencyKey = generateIdempotencyKey(
        secretToken,
        method,
        path,
        body
    );

    console.log(`\n🔑 User ID: ${userId}`);
    console.log(`🔑 Generated Hash: ${idempotencyKey.substring(0, 16)}...`);

    // Make request with user ID and hash
    const response = await fetch(url.toString(), {
        method: method,
        headers: {
            'Content-Type': 'application/json',
            'X-User-Id': userId.toString(),
            'Idempotency-Key': idempotencyKey
        },
        body: JSON.stringify(body)
    });

    const data = await response.json();
    const isReplay = response.headers.get('X-Idempotency-Replay') === 'true';

    return {
        data,
        status: response.status,
        isReplay,
        idempotencyKey
    };
}

// Example Usage
async function examples() {
    console.log('═══════════════════════════════════════════════════');
    console.log('  Secure Token-Based Idempotency Examples');
    console.log('═══════════════════════════════════════════════════');

    // Example 1: Create Order
    console.log('\n📦 Example 1: Create Order');
    const orderData = {
        user_id: USER_ID,
        items: [
            { product_id: 1, quantity: 2 }
        ]
    };

    try {
        const result1 = await makeSecureRequest(
            USER_ID,
            SECRET_TOKEN,
            '/orders',
            'POST',
            orderData
        );

        if (result1.status === 200 || result1.status === 201) {
            console.log('✓ Order Created:', JSON.stringify(result1.data, null, 2));
        } else {
            console.log('✗ Error:', result1.data);
        }

        // Make same request again - should be cached
        console.log('\n🔄 Making identical request...');
        const result2 = await makeSecureRequest(
            USER_ID,
            SECRET_TOKEN,
            '/orders',
            'POST',
            orderData
        );

        if (result2.isReplay) {
            console.log('✓ Cache Hit! Got replayed response');
        } else {
            console.log('⚠ No cache hit detected');
        }
        console.log('Response:', JSON.stringify(result2.data, null, 2));

    } catch (error) {
        console.error('❌ Error:', error.message);
    }

    // Example 2: Invalid Hash
    console.log('\n\n🚫 Example 2: Invalid Hash (Should Fail)');
    try {
        const response = await fetch(`${BASE_URL}/orders`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-User-Id': USER_ID.toString(),
                'Idempotency-Key': 'invalid-hash-12345'
            },
            body: JSON.stringify(orderData)
        });

        const data = await response.json();
        if (response.status === 403) {
            console.log('✓ Correctly rejected invalid hash');
            console.log('Error:', data.message);
        } else {
            console.log('✗ Unexpected response:', data);
        }
    } catch (error) {
        console.error('❌ Error:', error.message);
    }

    // Example 3: Key uniqueness
    console.log('\n\n🔀 Example 3: Different Data = Different Hashes');
    
    const data1 = { user_id: 1, items: [{ product_id: 1, quantity: 2 }] };
    const data2 = { user_id: 1, items: [{ product_id: 2, quantity: 1 }] };
    
    const key1 = generateIdempotencyKey(SECRET_TOKEN, 'POST', 'api/v1/orders', data1);
    const key2 = generateIdempotencyKey(SECRET_TOKEN, 'POST', 'api/v1/orders', data2);
    
    console.log('Hash for Order A:', key1.substring(0, 32) + '...');
    console.log('Hash for Order B:', key2.substring(0, 32) + '...');
    console.log('Hashes are different:', key1 !== key2 ? '✅ Yes' : '❌ No');

    // Example 4: Security - different tokens
    console.log('\n\n🔒 Example 4: Security - User-Specific Hashes');
    
    const token1 = 'user-1-secret-token';
    const token2 = 'user-2-secret-token';
    const sameData = { user_id: 1, items: [{ product_id: 1, quantity: 1 }] };
    
    const hashUser1 = generateIdempotencyKey(token1, 'POST', 'api/v1/orders', sameData);
    const hashUser2 = generateIdempotencyKey(token2, 'POST', 'api/v1/orders', sameData);
    
    console.log('User 1 Hash:', hashUser1.substring(0, 32) + '...');
    console.log('User 2 Hash:', hashUser2.substring(0, 32) + '...');
    console.log('Hashes are different:', hashUser1 !== hashUser2 ? '✅ Yes' : '❌ No');
    console.log('→ Same request, different users = different hashes (secure!)');

    console.log('\n═══════════════════════════════════════════════════');
    console.log('  ✓ All examples completed');
    console.log('═══════════════════════════════════════════════════');
    
    console.log('\n📚 Security Features:');
    console.log('  • Server validates hash against database');
    console.log('  • Each user has unique secret token');
    console.log('  • Tokens stored securely (keychain/encrypted storage)');
    console.log('  • Invalid hashes are rejected');
    console.log('  • Per-user token revocation possible');
}

// Client SDK Class
class SecureIdempotentClient {
    constructor(userId, secretToken, baseUrl) {
        this.userId = userId;
        this.secretToken = secretToken;
        this.baseUrl = baseUrl.replace(/\/$/, '');
    }

    generateKey(method, path, body) {
        const sortedBody = Object.keys(body).sort().reduce((acc, key) => {
            acc[key] = body[key];
            return acc;
        }, {});

        const payload = JSON.stringify({
            token: this.secretToken,
            request: {
                method: method.toUpperCase(),
                path: path.replace(/^\//, ''),
                body: sortedBody
            }
        });

        return crypto.createHash('sha256').update(payload).digest('hex');
    }

    async request(endpoint, options = {}) {
        const method = options.method || 'GET';
        const body = options.body || {};
        
        const url = new URL(endpoint, this.baseUrl);
        const path = url.pathname.replace(/^\//, '');
        
        const idempotencyKey = this.generateKey(method, path, body);

        const response = await fetch(url.toString(), {
            ...options,
            method,
            headers: {
                'Content-Type': 'application/json',
                'X-User-Id': this.userId.toString(),
                'Idempotency-Key': idempotencyKey,
                ...options.headers
            },
            body: JSON.stringify(body)
        });

        const data = await response.json();
        
        if (!response.ok) {
            throw new Error(data.message || `Request failed with status ${response.status}`);
        }

        return {
            data,
            isReplay: response.headers.get('X-Idempotency-Replay') === 'true'
        };
    }

    async createOrder(orderData) {
        return this.request('/api/v1/orders', {
            method: 'POST',
            body: orderData
        });
    }

    async authorizePayment(paymentData) {
        return this.request('/api/v1/payments', {
            method: 'POST',
            body: paymentData
        });
    }
}

// SDK Usage Example
async function sdkExample() {
    console.log('\n\n📦 SDK Usage Example:');
    console.log('═══════════════════════════════════════════════════\n');

    const client = new SecureIdempotentClient(
        USER_ID,
        SECRET_TOKEN,
        BASE_URL
    );

    try {
        const result = await client.createOrder({
            user_id: USER_ID,
            items: [{ product_id: 1, quantity: 3 }]
        });

        console.log('Order created:', result.data);
        console.log('Was cached?', result.isReplay ? 'Yes' : 'No');
    } catch (error) {
        console.error('Error:', error.message);
    }
}

// Run examples if executed directly
if (require.main === module) {
    examples()
        .then(() => sdkExample())
        .catch(console.error);
}

// Export for use in other modules
module.exports = {
    generateIdempotencyKey,
    makeSecureRequest,
    SecureIdempotentClient
};
