<?php

namespace App\Http\Middleware;

use App\Models\ServiceToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyServiceToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        if (empty($bearer)) {
            return response()->json([
                'code' => 'unauthorized',
                'message' => 'Missing service bearer token.',
                'retryable' => false,
            ], 401);
        }

        $hash = hash('sha256', $bearer);
        $token = ServiceToken::query()
            ->where('token_hash', $hash)
            ->where('is_active', true)
            ->first();

        if (!$token || ($token->expires_at && $token->expires_at->isPast())) {
            return response()->json([
                'code' => 'invalid_token',
                'message' => 'Invalid or expired service token.',
                'retryable' => false,
            ], 401);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('service_token', $token);

        return $next($request);
    }
}
