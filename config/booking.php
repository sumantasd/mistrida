<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mistri Response Timeout (Minutes)
    |--------------------------------------------------------------------------
    |
    | Default response window for a selected Mistri to accept or reject a
    | pending booking request before it expires.
    |
    */
    'response_timeout_minutes' => (int) env('BOOKING_RESPONSE_TIMEOUT_MINUTES', 60),
];
