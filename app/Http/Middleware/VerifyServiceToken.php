<?php

namespace App\Http\Middleware;

use App\Models\ServiceToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyServiceToken
{
    public function handle(Request $request, Closure $next, string ...$allowedTypes): Response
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

        if ($allowedTypes !== [] && !in_array((string) $token->service_type, $allowedTypes, true)) {
            return response()->json([
                'code' => 'forbidden_service_scope',
                'message' => 'This service token is not permitted to access this endpoint.',
                'retryable' => false,
            ], 403);
        }

        if (!$token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->save();
        }
        $request->attributes->set('service_token', $token);

        return $next($request);
    }
}
