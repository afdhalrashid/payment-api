<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ValidateIdempotencyKey
{
    /**
     * Handle an incoming request with idempotency validation.
     * 
     * Security Model:
     * 1. Client has user_id and their secret_token (stored securely)
     * 2. Client generates: hash = SHA-256(secret_token + request_data)
     * 3. Client sends: user_id + hash in headers
     * 4. Server fetches secret_token from database using user_id
     * 5. Server re-computes hash and validates it matches client's hash
     * 6. If valid, use hash as idempotency key
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only apply to state-changing methods
        if (!in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            return $next($request);
        }

        $userId = $request->header('X-User-Id');
        $clientHash = $request->header('Idempotency-Key');

        // Both user ID and hash are required
        if (!$userId || !$clientHash) {
            return response()->json([
                'success' => false,
                'error' => 'Missing required headers: X-User-Id and Idempotency-Key',
                'message' => 'Both X-User-Id and Idempotency-Key headers are required for secure idempotency'
            ], 400);
        }

        // Fetch user's secret token from database
        $user = DB::table('users')->where('id', $userId)->first(['id', 'secret_token']);

        if (!$user || !$user->secret_token) {
            return response()->json([
                'success' => false,
                'error' => 'Invalid user or missing secret token',
                'message' => 'User not found or secret token not configured'
            ], 401);
        }

        // Re-compute the hash on server side using user's secret token
        $serverHash = $this->generateIdempotencyKey($request, $user->secret_token);

        // Validate that client's hash matches server's computed hash
        if (!hash_equals($serverHash, $clientHash)) {
            return response()->json([
                'success' => false,
                'error' => 'Invalid idempotency key',
                'message' => 'The provided hash does not match the expected value. Ensure you are using the correct secret token and request data.'
            ], 403);
        }

        // Hash is valid - use it as idempotency key
        $idempotencyKey = $clientHash;

        // Check if this idempotency key has been used before
        $cacheKey = "idempotency:{$idempotencyKey}";
        $ttl = config('app.idempotency_ttl', 86400); // 24 hours default

        $cachedResponse = Redis::get($cacheKey);

        if ($cachedResponse) {
            $response = json_decode($cachedResponse, true);
            
            return response()->json($response['body'], $response['status'])
                ->withHeaders([
                    'X-Idempotency-Replay' => 'true',
                    'X-Original-Request-Time' => $response['timestamp'] ?? ''
                ]);
        }

        // Process the request
        $response = $next($request);

        // Cache successful responses (2xx status codes)
        if ($response->status() >= 200 && $response->status() < 300) {
            $responseData = [
                'body' => json_decode($response->getContent(), true),
                'status' => $response->status(),
                'timestamp' => now()->toIso8601String()
            ];

            Redis::setex($cacheKey, $ttl, json_encode($responseData));
        }

        return $response;
    }

    /**
     * Generate idempotency key from secret token and request data.
     * 
     * Algorithm: SHA-256(secretToken + requestMethod + requestPath + requestBody)
     *
     * @param Request $request
     * @param string $secretToken User's secret token from database
     * @return string
     */
    private function generateIdempotencyKey(Request $request, string $secretToken): string
    {
        // Normalize request data for consistent hashing
        $requestData = [
            'method' => $request->method(),
            'path' => $request->path(),
            'body' => $request->except(['_token', 'timestamp']), // Exclude volatile fields
        ];

        // Sort body keys for consistent hashing
        ksort($requestData['body']);

        $payload = json_encode([
            'token' => $secretToken,
            'request' => $requestData,
        ]);

        return hash('sha256', $payload);
    }
}
