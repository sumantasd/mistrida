<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Customer Routes
|--------------------------------------------------------------------------
|
| Customer-scoped endpoints (addresses, profile, etc.) protected by
| auth:sanctum and role:customer will be registered here.
|
*/

Route::prefix('customer')
    ->name('customer.')
    ->middleware(['auth:sanctum', 'role:customer'])
    ->group(function () {
        //
    });
