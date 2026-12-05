<?php

namespace App\Services\Otp\DTOs;

final readonly class OtpDeliveryResult
{
    public function __construct(
        public bool $success,
        public string $status,
        public ?string $providerReference = null,
        public ?string $errorMessage = null,
    ) {}
}
