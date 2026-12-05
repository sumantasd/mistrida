<?php

namespace App\Providers;

use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\OtpProviderFactory;
use App\Support\PhoneNumber;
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
        $this->app->bind(OtpProviderInterface::class, function ($app) {
            return $app->make(OtpProviderFactory::class)->make();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('otp-request', function (Request $request) {
            $phone = PhoneNumber::normalize($request->input('phone')) ?? 'unknown';

            return [
                Limit::perMinute(5)->by($request->ip().'|'.$phone),
                Limit::perHour(20)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $phone = PhoneNumber::normalize($request->input('phone')) ?? 'unknown';

            return [
                Limit::perMinute(10)->by($request->ip().'|'.$phone),
                Limit::perHour(30)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('auth-register', function (Request $request) {
            $phone = PhoneNumber::normalize($request->input('phone')) ?? 'unknown';

            return [
                Limit::perMinute(5)->by($request->ip().'|'.$phone),
                Limit::perHour(20)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $phone = PhoneNumber::normalize($request->input('phone')) ?? 'unknown';

            return [
                Limit::perMinute(10)->by($request->ip().'|'.$phone),
                Limit::perHour(30)->by((string) $request->ip()),
            ];
        });
    }
}
