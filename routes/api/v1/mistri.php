<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Mistri Partner Routes
|--------------------------------------------------------------------------
|
| Mistri-scoped endpoints (profile, KYC documents, availability, earnings)
| protected by auth:sanctum and role:mistri will be registered here.
|
*/

Route::prefix('mistri')
    ->name('mistri.')
    ->middleware(['auth:sanctum', 'role:mistri'])
    ->group(function () {
        //
    });
