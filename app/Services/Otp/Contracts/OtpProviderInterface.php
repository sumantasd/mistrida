<?php

namespace App\Services\Otp\Contracts;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Services\Otp\DTOs\OtpDeliveryResult;

interface OtpProviderInterface
{
    /**
     * Dispatch an OTP to the given identifier through the specified channel.
     */
    public function send(
        string $identifier,
        string $otp,
        OtpChannel $channel,
        OtpPurpose $purpose
    ): OtpDeliveryResult;
}
