<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\DeviceController;
use App\Http\Controllers\Api\V1\UniversalDeviceController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Authentication Routes
|--------------------------------------------------------------------------
*/

Route::prefix('auth')->name('auth.')->group(function () {
    Route::get('/config', [AuthController::class, 'config'])
        ->name('config');

    Route::post('/otp/request', [OtpController::class, 'request'])
        ->middleware('throttle:otp-request')
        ->name('otp.request');

    Route::post('/otp/verify', [OtpController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('otp.verify');

    Route::post('/register/customer', [AuthController::class, 'registerCustomer'])
        ->middleware('throttle:auth-register')
        ->name('register.customer');

    Route::post('/register/customer/password', [AuthController::class, 'registerCustomerWithPassword'])
        ->middleware('throttle:auth-register')
        ->name('register.customer.password');

    Route::post('/register/mistri', [AuthController::class, 'registerMistri'])
        ->middleware('throttle:auth-register')
        ->name('register.mistri');

    Route::post('/register/mistri/password', [AuthController::class, 'registerMistriWithPassword'])
        ->middleware('throttle:auth-register')
        ->name('register.mistri.password');

    Route::post('/firebase/verify', [AuthController::class, 'firebaseVerify'])
        ->middleware('throttle:auth-login')
        ->name('firebase.verify');

    Route::post('/login/customer', [AuthController::class, 'loginCustomer'])
        ->middleware('throttle:auth-login')
        ->name('login.customer');

    Route::post('/login/customer/password', [AuthController::class, 'loginCustomerWithPassword'])
        ->middleware('throttle:auth-login')
        ->name('login.customer.password');

    Route::post('/login/mistri', [AuthController::class, 'loginMistri'])
        ->middleware('throttle:auth-login')
        ->name('login.mistri');

    Route::post('/login/mistri/password', [AuthController::class, 'loginMistriWithPassword'])
        ->middleware('throttle:auth-login')
        ->name('login.mistri.password');

    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:otp-request')
        ->name('forgot-password');

    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:otp-verify')
        ->name('reset-password');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth:sanctum')
        ->name('logout');

    Route::post('/devices/anonymous', [UniversalDeviceController::class, 'registerAnonymous'])
        ->middleware('throttle:device-write')
        ->name('devices.anonymous.store');

    Route::post('/devices/anonymous/refresh', [UniversalDeviceController::class, 'refreshAnonymous'])
        ->middleware('throttle:device-write')
        ->name('devices.anonymous.refresh');

    Route::post('/devices/first-open', [UniversalDeviceController::class, 'firstOpen'])
        ->middleware('throttle:device-write')
        ->name('devices.first-open');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/devices', [DeviceController::class, 'index'])
            ->name('devices.index');

        Route::post('/devices', [DeviceController::class, 'store'])
            ->middleware('throttle:device-write')
            ->name('devices.store');

        Route::patch('/devices/{device}', [DeviceController::class, 'update'])
            ->middleware('throttle:device-write')
            ->name('devices.update');

        Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])
            ->name('devices.destroy');

        Route::delete('/devices', [DeviceController::class, 'destroyAll'])
            ->name('devices.destroy-all');
    });
});
