<?php

use App\Http\Controllers\Api\V1\Mistri\MistriBookingController;
use App\Http\Controllers\Api\V1\Mistri\MistriDeviceTokenController;
use App\Http\Controllers\Api\V1\Mistri\MistriFinanceController;
use App\Http\Controllers\Api\V1\Mistri\MistriReviewController;
use App\Http\Controllers\Api\V1\Mistri\MistriSelfController;
use App\Http\Controllers\Api\V1\SafetyComplaintController;
use App\Http\Controllers\Api\V1\UserSupportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Mistri Partner Routes
|--------------------------------------------------------------------------
|
| Mistri-scoped endpoints (profile, KYC documents, availability, earnings)
| protected by auth:sanctum, exact token ability:mistri, and Spatie role:mistri.
|
*/

Route::prefix('mistri')
    ->name('mistri.')
    ->middleware(['auth:sanctum', 'ability:mistri', 'role:mistri'])
    ->group(function () {
        Route::get('/profile', [MistriSelfController::class, 'profile'])->name('profile.show');
        Route::put('/profile', [MistriSelfController::class, 'updateProfile'])->name('profile.update');

        Route::prefix('kyc')->name('kyc.')->group(function () {
            Route::get('/', [MistriSelfController::class, 'kycStatus'])->name('status');
            Route::post('/documents', [MistriSelfController::class, 'uploadKycDocument'])
                ->middleware('throttle:20,1')
                ->name('documents.store');
            Route::get('/documents/{documentId}', [MistriSelfController::class, 'streamKycDocument'])->name('documents.show');
        });

        Route::get('/categories-skills', [MistriSelfController::class, 'categoriesAndSkills'])->name('categories-skills');
        Route::put('/categories-skills', [MistriSelfController::class, 'updateCategoriesAndSkills'])->name('categories-skills.update');
        Route::get('/availability', [MistriSelfController::class, 'availability'])->name('availability.index');
        Route::post('/availability/slots', [MistriSelfController::class, 'storeAvailabilitySlot'])->name('availability.slots.store');
        Route::delete('/availability/slots/{slot}', [MistriSelfController::class, 'destroyAvailabilitySlot'])->name('availability.slots.destroy');
        Route::get('/service-areas', [MistriSelfController::class, 'serviceAreas'])->name('service-areas');
        Route::put('/service-areas', [MistriSelfController::class, 'updateServiceAreas'])->name('service-areas.update');

        Route::post('/device-tokens', [MistriDeviceTokenController::class, 'store'])->name('device-tokens.store');
        Route::post('/device-tokens/refresh', [MistriDeviceTokenController::class, 'refresh'])->name('device-tokens.refresh');
        Route::delete('/device-tokens', [MistriDeviceTokenController::class, 'destroy'])->name('device-tokens.destroy');

        Route::prefix('bookings')->name('bookings.')->group(function () {
            Route::get('/', [MistriBookingController::class, 'index'])->name('index');
            Route::get('/{bookingId}', [MistriBookingController::class, 'show'])->name('show');
            Route::post('/{bookingId}/accept', [MistriBookingController::class, 'accept'])->name('accept');
            Route::post('/{bookingId}/reject', [MistriBookingController::class, 'reject'])->name('reject');
            Route::post('/{bookingId}/start', [MistriBookingController::class, 'start'])->name('start');
            Route::post('/{bookingId}/complete', [MistriBookingController::class, 'complete'])->name('complete');
            Route::get('/{bookingId}/payment', [MistriFinanceController::class, 'bookingPayment'])->name('payment.show');
        });

        Route::get('/earnings/summary', [MistriFinanceController::class, 'summary'])->name('earnings.summary');
        Route::get('/earnings', [MistriFinanceController::class, 'earnings'])->name('earnings.index');
        Route::get('/payouts', [MistriFinanceController::class, 'payouts'])->name('payouts.index');
        Route::post('/payouts', [MistriFinanceController::class, 'requestPayout'])->name('payouts.store');
        Route::get('/reviews', [MistriReviewController::class, 'index'])->name('reviews.index');
        Route::get('/reviews/summary', [MistriReviewController::class, 'summary'])->name('reviews.summary');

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
