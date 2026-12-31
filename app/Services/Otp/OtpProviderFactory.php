<?php

namespace App\Services\Otp;

use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\Providers\DevelopmentOtpProvider;
use App\Services\Otp\Providers\Msg91OtpProvider;
use App\Services\Otp\Providers\WhatsAppOtpProvider;
use InvalidArgumentException;

class OtpProviderFactory
{
    public function make(?string $driver = null): OtpProviderInterface
    {
        $driver ??= (string) config('otp.driver', 'development');

        return match ($driver) {
            'development' => app(DevelopmentOtpProvider::class),
            'whatsapp', 'whatsapp_otp' => app(WhatsAppOtpProvider::class),
            'msg91', 'msg91_otp', 'sms' => app(Msg91OtpProvider::class),
            default => throw new InvalidArgumentException("Unsupported or unconfigured OTP driver [{$driver}]."),
        };
    }
}
