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
        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(6)->by($request->ip());
        });

        // Customer booking actions (create, cancel, pay online) share one budget per
        // account. Real use is a few requests a day; this only stops scripted bursts.
        RateLimiter::for('bookings', function (Request $request) {
            return Limit::perMinute(10)->by('bookings:' . ($request->user()?->user_id ?? $request->ip()));
        });

        // Each feedback or report submission notifies every admin, so cap how fast
        // one customer can submit them.
        RateLimiter::for('reports', function (Request $request) {
            return Limit::perMinute(5)->by('reports:' . ($request->user()?->user_id ?? $request->ip()));
        });
    }
}
