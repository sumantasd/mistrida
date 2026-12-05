<?php

namespace App\Providers;

use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\OtpProviderFactory;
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
        //
    }
}
