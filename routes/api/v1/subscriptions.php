<?php

use App\Http\Controllers\Api\V1\Customer\CustomerSubscriptionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Subscription Routes
|--------------------------------------------------------------------------
*/

Route::prefix('customer/subscriptions')
    ->name('customer.subscriptions.')
    ->middleware(['auth:sanctum', 'ability:customer', 'role:customer'])
    ->group(function () {
        Route::get('/plans', [CustomerSubscriptionController::class, 'plans'])->name('plans');
        Route::get('/current', [CustomerSubscriptionController::class, 'current'])->name('current');
        Route::get('/benefits', [CustomerSubscriptionController::class, 'benefits'])->name('benefits');
        Route::get('/history', [CustomerSubscriptionController::class, 'history'])->name('history');
        Route::post('/purchase', [CustomerSubscriptionController::class, 'purchase'])->name('purchase');
        Route::post('/renew', [CustomerSubscriptionController::class, 'renew'])->name('renew');
        Route::post('/payments/{paymentId}/verify', [CustomerSubscriptionController::class, 'verifyPayment'])->name('payments.verify');
        Route::post('/{subscriptionId}/cancel', [CustomerSubscriptionController::class, 'cancel'])->name('cancel');
    });
