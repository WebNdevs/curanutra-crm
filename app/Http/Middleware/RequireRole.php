<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (!$user || !$user->is_active) {
            abort(403, 'Account inactive or unauthorized.');
        }

        if (!empty($roles) && !$user->hasRole(...$roles)) {
            abort(403, 'You do not have permission to access this module.');
        }

        $now = now();
        if (!$user->last_active_at || $user->last_active_at->lte($now->copy()->subMinute())) {
            DB::table('users')
                ->where('id', $user->id)
                ->update(['last_active_at' => $now]);
            $user->last_active_at = $now;
        }

        return $next($request);
    }
}
