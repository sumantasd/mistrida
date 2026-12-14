<?php

use App\Http\Controllers\Api\V1\UserNotificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Notification Routes
|--------------------------------------------------------------------------
|
| Authenticated Customer and Mistri notification endpoints protected by
| auth:sanctum with strict ownership enforcement.
|
*/

Route::prefix('notifications')
    ->name('notifications.')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::get('/', [UserNotificationController::class, 'index'])->name('index');
        Route::get('/unread-count', [UserNotificationController::class, 'unreadCount'])->name('unread-count');
        Route::post('/read-all', [UserNotificationController::class, 'markAllAsRead'])->name('read-all');
        Route::post('/{notificationId}/read', [UserNotificationController::class, 'markAsRead'])->name('read');
    });
