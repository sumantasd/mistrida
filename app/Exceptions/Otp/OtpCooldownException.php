<?php

namespace App\Exceptions\Otp;

use RuntimeException;

class OtpCooldownException extends RuntimeException
{
    public function __construct(
        public readonly int $retryAfterSeconds,
        string $message = 'Please wait before requesting another OTP.'
    ) {
        parent::__construct($message);
    }
}
