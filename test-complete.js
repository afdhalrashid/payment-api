#!/usr/bin/env node

/**
 * Comprehensive Secure Idempotency Test Suite
 * Tests all scenarios with properly generated hashes
 */

const crypto = require('crypto');
const http = require('http');

// Configuration
const BASE_URL = 'localhost';
const PORT = 8000;
const USER_ID = 1;
const SECRET_TOKEN = 'test-secret-token-12345';

// Colors for terminal output
const colors = {
    green: '\x1b[32m',
    blue: '\x1b[34m',
    yellow: '\x1b[33m',
    red: '\x1b[31m',
    reset: '\x1b[0m'
};

/**
 * Generate idempotency key using secure algorithm matching PHP's json_encode
 */
function generateIdempotencyKey(secretToken, method, path, body) {
    // Sort body keys (only top-level to match PHP's ksort behavior)
    const sortedKeys = Object.keys(body).sort();
    const sortedBody = {};
    sortedKeys.forEach(key => {
        sortedBody[key] = body[key];
    });
    
    // Create payload and manually escape slashes to match PHP's json_encode
    let payload = JSON.stringify({
        token: secretToken,
        request: {
            method: method,
            path: path,
            body: sortedBody
        }
    });
    
    // PHP's json_encode escapes forward slashes by default
    payload = payload.replace(/\//g, '\\/');
    
    return crypto.createHash('sha256').update(payload).digest('hex');
}

/**
 * Make HTTP request
 */
function makeRequest(method, path, headers, body) {
    return new Promise((resolve, reject) => {
        const options = {
            hostname: BASE_URL,
            port: PORT,
            path: `/api/v1${path}`,
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                ...headers
            }
        };

        const req = http.request(options, (res) => {
            let data = '';

            res.on('data', (chunk) => {
                data += chunk;
            });

            res.on('end', () => {
                resolve({
                    statusCode: res.statusCode,
                    headers: res.headers,
                    body: JSON.parse(data)
                });
            });
        });

        req.on('error', reject);

        if (body) {
            req.write(JSON.stringify(body));
        }

        req.end();
    });
}

/**
 * Test runner
 */
async function runTests() {
    console.log(`${colors.blue}═══════════════════════════════════════════════════${colors.reset}`);
    console.log(`${colors.blue}  Secure Token-Based Idempotency - Full Test Suite${colors.reset}`);
    console.log(`${colors.blue}═══════════════════════════════════════════════════${colors.reset}\n`);

    let passedTests = 0;
    let failedTests = 0;

    // Test 1: Valid hash (should succeed)
    console.log(`${colors.yellow}Test 1: Create Order with Valid Hash${colors.reset}`);
    try {
        const body = {
            items: [{ product_id: 1, quantity: 2 }],
            user_id: USER_ID
        };
        
        const hash = generateIdempotencyKey(SECRET_TOKEN, 'POST', 'api/v1/orders', body);
        console.log(`Generated Hash: ${hash}`);
        
        const response = await makeRequest('POST', '/orders', {
            'X-User-Id': USER_ID,
            'Idempotency-Key': hash
        }, body);

        if (response.statusCode === 201 && response.body.success) {
            console.log(`${colors.green}✓ PASS${colors.reset} - Order created: ${response.body.data.order_number}\n`);
            passedTests++;
        } else {
            console.log(`${colors.red}✗ FAIL${colors.reset} - Unexpected response: ${response.statusCode}\n`);
            failedTests++;
        }
    } catch (error) {
        console.log(`${colors.red}✗ FAIL${colors.reset} - ${error.message}\n`);
        failedTests++;
    }

    // Test 2: Duplicate request (should return cached)
    console.log(`${colors.yellow}Test 2: Duplicate Request (Cache Hit)${colors.reset}`);
    try {
        const body = {
            items: [{ product_id: 1, quantity: 2 }],
            user_id: USER_ID
        };
        
        const hash = generateIdempotencyKey(SECRET_TOKEN, 'POST', 'api/v1/orders', body);
        
        const response = await makeRequest('POST', '/orders', {
            'X-User-Id': USER_ID,
            'Idempotency-Key': hash
        }, body);

        if (response.headers['x-idempotency-replay'] === 'true') {
            console.log(`${colors.green}✓ PASS${colors.reset} - Cache hit detected: X-Idempotency-Replay: true\n`);
            passedTests++;
        } else {
            console.log(`${colors.red}✗ FAIL${colors.reset} - No cache hit detected\n`);
            failedTests++;
        }
    } catch (error) {
        console.log(`${colors.red}✗ FAIL${colors.reset} - ${error.message}\n`);
        failedTests++;
    }

    // Test 3: Invalid hash (should be rejected)
    console.log(`${colors.yellow}Test 3: Invalid Hash (Wrong Secret Token)${colors.reset}`);
    try {
        const body = {
            items: [{ product_id: 1, quantity: 2 }],
            user_id: USER_ID
        };
        
        const wrongToken = 'wrong-token-12345';
        const hash = generateIdempotencyKey(wrongToken, 'POST', 'api/v1/orders', body);
        
        const response = await makeRequest('POST', '/orders', {
            'X-User-Id': USER_ID,
            'Idempotency-Key': hash
        }, body);

        if (response.statusCode === 403 && !response.body.success) {
            console.log(`${colors.green}✓ PASS${colors.reset} - Invalid hash rejected: ${response.body.error}\n`);
            passedTests++;
        } else {
            console.log(`${colors.red}✗ FAIL${colors.reset} - Invalid hash was accepted!\n`);
            failedTests++;
        }
    } catch (error) {
        console.log(`${colors.red}✗ FAIL${colors.reset} - ${error.message}\n`);
        failedTests++;
    }

    // Test 4: Missing headers (should be rejected)
    console.log(`${colors.yellow}Test 4: Missing Required Headers${colors.reset}`);
    try {
        const body = {
            items: [{ product_id: 1, quantity: 2 }],
            user_id: USER_ID
        };
        
        const response = await makeRequest('POST', '/orders', {}, body);

        if (response.statusCode === 400 && !response.body.success) {
            console.log(`${colors.green}✓ PASS${colors.reset} - Missing headers rejected: ${response.body.error}\n`);
            passedTests++;
        } else {
            console.log(`${colors.red}✗ FAIL${colors.reset} - Request without headers was accepted!\n`);
            failedTests++;
        }
    } catch (error) {
        console.log(`${colors.red}✗ FAIL${colors.reset} - ${error.message}\n`);
        failedTests++;
    }

    // Test 5: Different body = different hash
    console.log(`${colors.yellow}Test 5: Different Body Generates Different Hash${colors.reset}`);
    try {
        const body1 = {
            items: [{ product_id: 1, quantity: 2 }],
            user_id: USER_ID
        };
        
        const body2 = {
            items: [{ product_id: 2, quantity: 1 }],
            user_id: USER_ID
        };
        
        const hash1 = generateIdempotencyKey(SECRET_TOKEN, 'POST', 'api/v1/orders', body1);
        const hash2 = generateIdempotencyKey(SECRET_TOKEN, 'POST', 'api/v1/orders', body2);
        
        if (hash1 !== hash2) {
            console.log(`Hash 1: ${hash1}`);
            console.log(`Hash 2: ${hash2}`);
            
            const response = await makeRequest('POST', '/orders', {
                'X-User-Id': USER_ID,
                'Idempotency-Key': hash2
            }, body2);

            if (response.statusCode === 201 && response.body.success) {
                console.log(`${colors.green}✓ PASS${colors.reset} - Different hash created new order: ${response.body.data.order_number}\n`);
                passedTests++;
            } else {
                console.log(`${colors.red}✗ FAIL${colors.reset} - Order creation failed\n`);
                failedTests++;
            }
        } else {
            console.log(`${colors.red}✗ FAIL${colors.reset} - Hashes should be different!\n`);
            failedTests++;
        }
    } catch (error) {
        console.log(`${colors.red}✗ FAIL${colors.reset} - ${error.message}\n`);
        failedTests++;
    }

    // Summary
    console.log(`${colors.blue}═══════════════════════════════════════════════════${colors.reset}`);
    console.log(`${colors.blue}  Test Summary${colors.reset}`);
    console.log(`${colors.blue}═══════════════════════════════════════════════════${colors.reset}`);
    console.log(`${colors.green}Passed: ${passedTests}${colors.reset}`);
    console.log(`${colors.red}Failed: ${failedTests}${colors.reset}`);
    console.log(`Total: ${passedTests + failedTests}\n`);

    if (failedTests === 0) {
        console.log(`${colors.green}🎉 All tests passed! Secure idempotency is working perfectly.${colors.reset}\n`);
    } else {
        console.log(`${colors.red}⚠️  Some tests failed. Please review the implementation.${colors.reset}\n`);
    }
}

// Run tests
runTests().catch(console.error);
