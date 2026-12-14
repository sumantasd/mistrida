<?php

use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\PublicWebsiteApiController;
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
    require __DIR__.'/api/v1/admin.php';
    require __DIR__.'/api/v1/customer.php';
    require __DIR__.'/api/v1/mistri.php';
    require __DIR__.'/api/v1/services.php';
    require __DIR__.'/api/v1/bookings.php';
    require __DIR__.'/api/v1/subscriptions.php';
    require __DIR__.'/api/v1/notifications.php';

    Route::get('/payments/config', [PaymentWebhookController::class, 'publicConfig'])->name('payments.config');
    Route::post('/webhooks/{providerKey}', [PaymentWebhookController::class, 'handle'])
        ->middleware('throttle:60,1')
        ->name('webhooks.handle');

    Route::prefix('website')->name('website.')->group(function () {
        Route::get('/homepage', [PublicWebsiteApiController::class, 'homepage'])->name('homepage');
        Route::get('/pages/{slug}', [PublicWebsiteApiController::class, 'page'])->name('pages.show');
        Route::get('/navigation', [PublicWebsiteApiController::class, 'navigation'])->name('navigation');
        Route::get('/footer', [PublicWebsiteApiController::class, 'footer'])->name('footer');
        Route::get('/banners', [PublicWebsiteApiController::class, 'banners'])->name('banners');
        Route::get('/testimonials', [PublicWebsiteApiController::class, 'testimonials'])->name('testimonials');
        Route::get('/settings', [PublicWebsiteApiController::class, 'settings'])->name('settings');
        Route::post('/inquiries', [PublicWebsiteApiController::class, 'submitInquiry'])
            ->middleware('throttle:5,1')
            ->name('inquiries.store');
        Route::post('/reverse-geocode', [PublicWebsiteApiController::class, 'reverseGeocode'])
            ->middleware('throttle:20,1')
            ->name('reverse-geocode');
        Route::get('/search', [PublicWebsiteApiController::class, 'search'])
            ->middleware('throttle:60,1')
            ->name('search');
    });

    Route::get('/services/{serviceId}/mistris', [PublicWebsiteApiController::class, 'serviceMistris'])->name('services.mistris');
    Route::get('/mistris/{mistriSlug}', [PublicWebsiteApiController::class, 'mistriProfile'])->name('mistris.show');
    Route::get('/mistris/{mistriSlug}/availability', [PublicWebsiteApiController::class, 'mistriAvailability'])->name('mistris.availability');
});
