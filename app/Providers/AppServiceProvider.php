<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('webhook-ingress', function (Request $request) {
            $channel = (string) $request->route('channel', 'default');
            return Limit::perMinute(1500)->by($request->ip() . '|' . $channel);
        });

        RateLimiter::for('service-api', function (Request $request) {
            $token = $request->attributes->get('service_token');
            if ($token && $token->service_type === 'wordpress_bridge') {
                return Limit::perMinute(600)->by('wp:' . $token->id);
            }

            return Limit::perMinute(6000)->by('svc:' . ($token?->id ?? $request->ip()));
        });
    }
}
