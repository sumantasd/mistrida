<?php

use App\Http\Controllers\Api\V1\PublicServiceCatalogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mistri Da API v1 - Services & Discovery Routes
|--------------------------------------------------------------------------
|
| Public/Customer-facing active catalog endpoints. Only active categories,
| subcategories, services, add-ons, and FAQs are returned.
|
*/

Route::prefix('services')->name('services.')->group(function () {
    Route::get('/categories', [PublicServiceCatalogController::class, 'categories'])->name('categories');
    Route::get('/', [PublicServiceCatalogController::class, 'services'])->name('index');
    Route::get('/{slug}', [PublicServiceCatalogController::class, 'showService'])->name('show');
});
