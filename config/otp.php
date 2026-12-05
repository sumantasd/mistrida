<?php

return [
    /*
    |--------------------------------------------------------------------------
    | OTP Security & Lifecycle Configuration
    |--------------------------------------------------------------------------
    */

    'length' => (int) env('OTP_LENGTH', 6),

    'expiry_seconds' => (int) env('OTP_EXPIRY_SECONDS', 300),

    'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),

    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    'default_channel' => env('OTP_DEFAULT_CHANNEL', 'whatsapp'),

    /*
    |--------------------------------------------------------------------------
    | OTP Delivery Driver
    |--------------------------------------------------------------------------
    |
    | Supported in Step 4B: "development" (safe non-sending driver).
    | Official WhatsApp / SMS adapters will be registered here in later steps.
    |
    */

    'driver' => env('OTP_DRIVER', 'development'),
];
