<?php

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
        //
    });
