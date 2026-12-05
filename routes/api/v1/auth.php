<?php

use App\Http\Controllers\Api\V1\Auth\OtpController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Authentication Routes
|--------------------------------------------------------------------------
*/

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('/otp/request', [OtpController::class, 'request'])
        ->middleware('throttle:otp-request')
        ->name('otp.request');

    Route::post('/otp/verify', [OtpController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('otp.verify');
});
