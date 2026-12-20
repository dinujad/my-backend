<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ErpTokenMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('erp.token');

        if (strlen($token) < 32) {
            return response()->json(['message' => 'The ERP link is not set up. Set ERP_API_TOKEN (32 characters or more).'], 503);
        }

        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Wrong ERP token.'], 401);
        }

        return $next($request);
    }
}
