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
        // Rate limiter API mobile berbasis user_id (fallback IP) agar staf RSAB
        // yang berbagi 1 IP NAT/WiFi rumah sakit tidak saling memicu HTTP 429.
        $byUserOrIp = static function (Request $request, string $scope): string {
            $uid = $request->user()?->id;
            return $uid ? "{$scope}:user:{$uid}" : "{$scope}:ip:{$request->ip()}";
        };

        RateLimiter::for('mobile_admin', static fn (Request $request) => Limit::perMinute(120)->by($byUserOrIp($request, 'mobile_admin')));
        RateLimiter::for('mobile_ticket_submit', static fn (Request $request) => Limit::perMinute(30)->by($byUserOrIp($request, 'mobile_ticket_submit')));
        RateLimiter::for('mobile_ticket_action', static fn (Request $request) => Limit::perMinute(60)->by($byUserOrIp($request, 'mobile_ticket_action')));
        RateLimiter::for('mobile_qr', static fn (Request $request) => Limit::perMinute(30)->by($byUserOrIp($request, 'mobile_qr')));
        RateLimiter::for('mobile_sensitive', static fn (Request $request) => Limit::perMinute(15)->by($byUserOrIp($request, 'mobile_sensitive')));
    }
}
