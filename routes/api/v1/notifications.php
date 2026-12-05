<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Notification Routes
|--------------------------------------------------------------------------
|
| Authenticated notification endpoints protected by auth:sanctum will be
| registered here.
|
*/

Route::prefix('notifications')
    ->name('notifications.')
    ->middleware('auth:sanctum')
    ->group(function () {
        //
    });
