<?php

namespace App\Providers;

use App\Observers\ActivityObserver;
use App\Services\MobileTokens;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        Auth::viaRequest('mobile-bearer', fn (Request $request) => app(MobileTokens::class)->resolve($request));

        RateLimiter::for('login', function (Request $request): array {
            $input = $request->input('email');
            $email = is_string($input) ? mb_strtolower(trim(substr($input, 0, 254))) : '';

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('attempt:'.hash('sha256', $request->ip().'|'.$email)),
            ];
        });

        RateLimiter::for('self-order', function (Request $request): array {
            return [Limit::perMinute(10)->by('self-order:'.$request->ip())];
        });

        RateLimiter::for('mobile-login', function (Request $request): array {
            $input = $request->input('email');
            $email = is_string($input) ? mb_strtolower(trim(substr($input, 0, 254))) : '';

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('attempt:'.hash('sha256', $request->ip().'|'.$email)),
            ];
        });

        // Audit trail for master data (see App\Observers\ActivityObserver)
        foreach (array_keys(ActivityObserver::MODELS) as $model) {
            $model::observe(ActivityObserver::class);
        }
    }
}
