<?php

namespace App\Services\Otp;

use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\Providers\DevelopmentOtpProvider;
use InvalidArgumentException;

class OtpProviderFactory
{
    public function make(?string $driver = null): OtpProviderInterface
    {
        $driver ??= (string) config('otp.driver', 'development');

        return match ($driver) {
            'development' => app(DevelopmentOtpProvider::class),
            default => throw new InvalidArgumentException("Unsupported or unconfigured OTP driver [{$driver}]."),
        };
    }
}
