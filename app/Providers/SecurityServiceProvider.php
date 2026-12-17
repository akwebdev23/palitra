<?php

namespace App\Providers;

use App\Helpers\LoginRateLimitKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class SecurityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $key = LoginRateLimitKey::from(
                (string) $request->string('email', '', strict: true),
                (string) $request->ip(),
            );

            return Limit::perMinute(config('auth.login_rate_limit'))->by($key);
        });
    }
}
