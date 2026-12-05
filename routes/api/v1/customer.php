<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Customer Routes
|--------------------------------------------------------------------------
|
| Customer-scoped endpoints (addresses, profile, etc.) protected by
| auth:sanctum, exact token ability:customer, and Spatie role:customer.
|
*/

Route::prefix('customer')
    ->name('customer.')
    ->middleware(['auth:sanctum', 'ability:customer', 'role:customer'])
    ->group(function () {
        //
    });
