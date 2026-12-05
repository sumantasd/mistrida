<?php

namespace App\Services\Otp\Providers;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use Illuminate\Support\Str;

/**
 * Safe non-sending OTP provider for local/testing development.
 * Never logs plaintext OTPs or sends external messages.
 */
class DevelopmentOtpProvider implements OtpProviderInterface
{
    public function send(
        string $identifier,
        string $otp,
        OtpChannel $channel,
        OtpPurpose $purpose
    ): OtpDeliveryResult {
        return new OtpDeliveryResult(
            success: true,
            status: 'dispatched_dev',
            providerReference: 'dev-'.Str::uuid()->toString(),
        );
    }
}
