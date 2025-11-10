<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $request->header('X-Request-ID') ?? Str::uuid()->toString();
        
        $request->headers->set('X-Request-ID', $correlationId);
        
        $response = $next($request);
        
        $response->headers->set('X-Request-ID', $correlationId);
        
        return $response;
    }
}
