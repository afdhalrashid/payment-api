/**
 * Token-Based Idempotency Key Generator
 * 
 * This utility generates idempotency keys using your company's approach:
 * SHA-256(userToken + requestMethod + requestPath + requestBody + salt)
 * 
 * Usage:
 *   node generate-idempotency-key.js
 */

const crypto = require('crypto');

// Configuration
const USER_TOKEN = 'user-abc-123-xyz';
const SALT = 'your-company-secret-salt';
const BASE_URL = 'http://localhost:8000/api/v1';

/**
 * Generate idempotency key from request parameters
 */
function generateIdempotencyKey(userToken, method, path, body, salt) {
    // Normalize body by sorting keys
    const sortedBody = Object.keys(body)
        .sort()
        .reduce((acc, key) => {
            acc[key] = body[key];
            return acc;
        }, {});

    // Create payload matching server-side algorithm
    const payload = JSON.stringify({
        token: userToken,
        request: {
            method: method.toUpperCase(),
            path: path,
            body: sortedBody
        },
        salt: salt
    });

    // Generate SHA-256 hash
    return crypto.createHash('sha256').update(payload).digest('hex');
}

/**
 * Make an idempotent API request
 */
async function makeIdempotentRequest(endpoint, method, body) {
    const url = new URL(endpoint, BASE_URL);
    const path = url.pathname.replace(/^\//, ''); // Remove leading slash

    // Generate idempotency key
    const idempotencyKey = generateIdempotencyKey(
        USER_TOKEN,
        method,
        path,
        body,
        SALT
    );

    console.log(`\n🔑 Generated Idempotency Key: ${idempotencyKey}`);

    // Make request
    const response = await fetch(url.toString(), {
        method: method,
        headers: {
            'Content-Type': 'application/json',
            'User-Token': USER_TOKEN,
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
    console.log('  Token-Based Idempotency Key Examples');
    console.log('═══════════════════════════════════════════════════');

    // Example 1: Create Order
    console.log('\n📦 Example 1: Create Order');
    const orderData = {
        user_id: 1,
        items: [
            { product_id: 1, quantity: 2 }
        ]
    };

    try {
        const result1 = await makeIdempotentRequest('/orders', 'POST', orderData);
        console.log('✓ Response:', JSON.stringify(result1.data, null, 2));
        console.log(`✓ Is Cached? ${result1.isReplay ? 'Yes' : 'No'}`);

        // Make same request again
        console.log('\n🔄 Making identical request...');
        const result2 = await makeIdempotentRequest('/orders', 'POST', orderData);
        console.log(`✓ Is Cached? ${result2.isReplay ? 'Yes ✅' : 'No'}`);
        console.log('✓ Same key generated:', result1.idempotencyKey === result2.idempotencyKey);

    } catch (error) {
        console.error('❌ Error:', error.message);
    }

    // Example 2: Authorize Payment
    console.log('\n\n💳 Example 2: Authorize Payment');
    const paymentData = {
        order_id: 1,
        amount: 19800,
        currency: 'MYR',
        payment_method: 'credit_card',
        payment_details: {
            card_last4: '4242',
            card_brand: 'visa'
        }
    };

    try {
        const result = await makeIdempotentRequest('/payments', 'POST', paymentData);
        console.log('✓ Response:', JSON.stringify(result.data, null, 2));
    } catch (error) {
        console.error('❌ Error:', error.message);
    }

    // Example 3: Show key changes with different data
    console.log('\n\n🔀 Example 3: Key Changes with Different Data');
    
    const data1 = { user_id: 1, items: [{ product_id: 1, quantity: 2 }] };
    const data2 = { user_id: 1, items: [{ product_id: 2, quantity: 1 }] };
    
    const key1 = generateIdempotencyKey(USER_TOKEN, 'POST', 'api/v1/orders', data1, SALT);
    const key2 = generateIdempotencyKey(USER_TOKEN, 'POST', 'api/v1/orders', data2, SALT);
    
    console.log('Key for Order A:', key1);
    console.log('Key for Order B:', key2);
    console.log('Keys are different:', key1 !== key2 ? '✅ Yes' : '❌ No');

    // Example 4: Key independence across users
    console.log('\n\n👥 Example 4: User-Specific Keys');
    
    const dataX = { user_id: 1, items: [{ product_id: 1, quantity: 1 }] };
    
    const keyUserA = generateIdempotencyKey('user-a-token', 'POST', 'api/v1/orders', dataX, SALT);
    const keyUserB = generateIdempotencyKey('user-b-token', 'POST', 'api/v1/orders', dataX, SALT);
    
    console.log('User A Key:', keyUserA);
    console.log('User B Key:', keyUserB);
    console.log('Keys are different:', keyUserA !== keyUserB ? '✅ Yes' : '❌ No');
    console.log('→ Same request, different users = different keys (secure!)');

    console.log('\n═══════════════════════════════════════════════════');
    console.log('  ✓ All examples completed');
    console.log('═══════════════════════════════════════════════════\n');
}

// Run examples if executed directly
if (require.main === module) {
    examples().catch(console.error);
}

// Export for use in other modules
module.exports = {
    generateIdempotencyKey,
    makeIdempotentRequest
};
