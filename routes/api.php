<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'Mistri Da API v1 is operational.',
            'data' => [
                'version' => 'v1',
            ],
        ]);
    })->name('health');

    Route::get('/user', function (Request $request) {
        return response()->json([
            'success' => true,
            'message' => 'Authenticated user retrieved.',
            'data' => $request->user(),
        ]);
    })->middleware('auth:sanctum')->name('user');

    require __DIR__.'/api/v1/auth.php';
    require __DIR__.'/api/v1/customer.php';
    require __DIR__.'/api/v1/mistri.php';
    require __DIR__.'/api/v1/services.php';
    require __DIR__.'/api/v1/bookings.php';
    require __DIR__.'/api/v1/subscriptions.php';
    require __DIR__.'/api/v1/notifications.php';
});
