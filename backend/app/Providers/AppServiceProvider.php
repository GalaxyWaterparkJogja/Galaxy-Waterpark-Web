<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        RateLimiter::for('public', function (Request $request) {
            return Limit::perMinute((int) config('rate_limiting.public_per_minute', 120))
                ->by($request->ip());
        });

        RateLimiter::for('review-submissions', function (Request $request) {
            return Limit::perMinutes(15, (int) config('rate_limiting.review_submissions_per_15_minutes', 5))
                ->by($request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            $email = Str::lower((string) $request->input('email', ''));

            return Limit::perMinutes(15, (int) config('rate_limiting.admin_login_per_15_minutes', 5))
                ->by($request->ip().'|'.$email);
        });

        RateLimiter::for('admin-dashboard', function (Request $request) {
            return Limit::perMinute((int) config('rate_limiting.admin_dashboard_per_minute', 120))
                ->by((string) $request->user()?->getAuthIdentifier());
        });
    }
}
