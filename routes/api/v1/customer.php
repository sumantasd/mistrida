<?php

use App\Http\Controllers\Api\V1\Customer\CustomerBookingController;
use App\Http\Controllers\Api\V1\Customer\CustomerDeviceTokenController;
use App\Http\Controllers\Api\V1\Customer\CustomerOfferController;
use App\Http\Controllers\Api\V1\Customer\CustomerPaymentController;
use App\Http\Controllers\Api\V1\Customer\CustomerProfileController;
use App\Http\Controllers\Api\V1\Customer\CustomerReviewController;
use App\Http\Controllers\Api\V1\Customer\CustomerWebViewSessionController;
use App\Http\Controllers\Api\V1\SafetyComplaintController;
use App\Http\Controllers\Api\V1\UserSupportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Customer Routes
|--------------------------------------------------------------------------
|
| Customer-scoped endpoints (addresses, profile, bookings) protected by
| auth:sanctum, exact token ability:customer, and Spatie role:customer.
|
*/

Route::prefix('customer')
    ->name('customer.')
    ->group(function () {
        Route::post('/webview/redeem-native-token', [CustomerWebViewSessionController::class, 'redeemNativeToken'])
            ->middleware('throttle:20,1')
            ->name('webview.redeem-native-token');
    });

Route::prefix('customer')
    ->name('customer.')
    ->middleware(['auth:sanctum', 'ability:customer', 'role:customer'])
    ->group(function () {
        Route::get('/profile', [CustomerProfileController::class, 'show'])->name('profile.show');
        Route::put('/profile', [CustomerProfileController::class, 'update'])->name('profile.update');

        Route::post('/webview/session-exchange', [CustomerWebViewSessionController::class, 'exchange'])
            ->middleware('throttle:30,1')
            ->name('webview.session-exchange');
        Route::post('/webview/logout', [CustomerWebViewSessionController::class, 'logout'])
            ->middleware('throttle:30,1')
            ->name('webview.logout');

        Route::post('/device-tokens', [CustomerDeviceTokenController::class, 'store'])
            ->middleware('throttle:device-write')
            ->name('device-tokens.store');
        Route::post('/device-tokens/refresh', [CustomerDeviceTokenController::class, 'refresh'])
            ->middleware('throttle:device-write')
            ->name('device-tokens.refresh');
        Route::delete('/device-tokens', [CustomerDeviceTokenController::class, 'destroy'])
            ->middleware('throttle:device-write')
            ->name('device-tokens.destroy');

        Route::prefix('addresses')->name('addresses.')->group(function () {
            Route::get('/', [CustomerProfileController::class, 'addresses'])->name('index');
            Route::post('/', [CustomerProfileController::class, 'storeAddress'])->name('store');
            Route::put('/{addressId}', [CustomerProfileController::class, 'updateAddress'])->name('update');
            Route::delete('/{addressId}', [CustomerProfileController::class, 'destroyAddress'])->name('destroy');
            Route::patch('/{addressId}/default', [CustomerProfileController::class, 'setDefaultAddress'])->name('default');
        });

        Route::get('/services/{serviceId}/eligible-mistris', [CustomerBookingController::class, 'eligibleMistris'])->name('eligible-mistris');

        Route::prefix('bookings')->name('bookings.')->group(function () {
            Route::get('/', [CustomerBookingController::class, 'index'])->name('index');
            Route::post('/', [CustomerBookingController::class, 'store'])->name('store');
            Route::get('/{bookingId}', [CustomerBookingController::class, 'show'])->name('show');
            Route::post('/{bookingId}/confirm', [CustomerBookingController::class, 'confirm'])->name('confirm');
            Route::post('/{bookingId}/cancel', [CustomerBookingController::class, 'cancel'])->name('cancel');
            Route::get('/{bookingId}/payment', [CustomerPaymentController::class, 'showForBooking'])->name('payment.show');
            Route::post('/{bookingId}/payment/cash-instructions', [CustomerPaymentController::class, 'cashInstructions'])->name('payment.cash-instructions');
            Route::post('/{bookingId}/payment/online', [CustomerPaymentController::class, 'initiateOnline'])->name('payment.online');
            Route::post('/{bookingId}/review', [CustomerReviewController::class, 'store'])->name('review.store');
        });

        Route::get('/reviews', [CustomerReviewController::class, 'index'])->name('reviews.index');

        Route::get('/offers', [CustomerOfferController::class, 'index'])->name('offers.index');
        Route::post('/offers/validate-coupon', [CustomerOfferController::class, 'validateCoupon'])->name('offers.validate-coupon');
        Route::get('/offers/redemptions', [CustomerOfferController::class, 'redemptions'])->name('offers.redemptions');
        Route::get('/banners', [CustomerOfferController::class, 'banners'])->name('banners.index');

        Route::get('/payments', [CustomerPaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments/{paymentId}/verify', [CustomerPaymentController::class, 'verifyCallback'])->name('payments.verify');
        Route::get('/payments/{paymentId}/status', [CustomerPaymentController::class, 'syncStatus'])->name('payments.status');

        Route::prefix('support')->name('support.')->group(function () {
            Route::get('/', [UserSupportController::class, 'index'])->name('index');
            Route::post('/', [UserSupportController::class, 'store'])->name('store');
            Route::get('/attachments/{attachmentId}', [UserSupportController::class, 'streamAttachment'])->name('attachment');
            Route::get('/{ticketId}', [UserSupportController::class, 'show'])->name('show');
            Route::post('/{ticketId}/reply', [UserSupportController::class, 'reply'])->name('reply');
        });

        Route::prefix('safety-complaints')->name('safety-complaints.')->group(function () {
            Route::get('/eligible-bookings', [SafetyComplaintController::class, 'eligibleBookings'])->name('eligible-bookings');
            Route::get('/', [SafetyComplaintController::class, 'index'])->name('index');
            Route::post('/', [SafetyComplaintController::class, 'store'])->name('store');
            Route::get('/attachments/{attachmentId}', [SafetyComplaintController::class, 'streamAttachment'])->name('attachment');
            Route::get('/{complaintId}', [SafetyComplaintController::class, 'show'])->name('show');
        });
    });
