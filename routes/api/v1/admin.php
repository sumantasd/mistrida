<?php

use App\Http\Controllers\Api\V1\Admin\AdminAuditLogController;
use App\Http\Controllers\Api\V1\Admin\AdminBookingController;
use App\Http\Controllers\Api\V1\Admin\AdminCustomerController;
use App\Http\Controllers\Api\V1\Admin\AdminFinanceController;
use App\Http\Controllers\Api\V1\Admin\AdminGatewayController;
use App\Http\Controllers\Api\V1\Admin\AdminKycController;
use App\Http\Controllers\Api\V1\Admin\AdminLocationController;
use App\Http\Controllers\Api\V1\Admin\AdminMaintenanceController;
use App\Http\Controllers\Api\V1\Admin\AdminMistriController;
use App\Http\Controllers\Api\V1\Admin\AdminNotificationController;
use App\Http\Controllers\Api\V1\Admin\AdminOfferController;
use App\Http\Controllers\Api\V1\Admin\AdminReportController;
use App\Http\Controllers\Api\V1\Admin\AdminSubscriptionController;
use App\Http\Controllers\Api\V1\Admin\AdminWebsiteController;
use App\Http\Controllers\Api\V1\Admin\AdminReviewController;
use App\Http\Controllers\Api\V1\Admin\AdminServiceCatalogController;
use App\Http\Controllers\Api\V1\Admin\AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\AdminSupportController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth:sanctum', 'role:super_admin|admin|staff'])
    ->group(function () {
        Route::middleware('permission:customers.manage')->prefix('customers')->name('customers.')->group(function () {
            Route::get('/', [AdminCustomerController::class, 'index'])->name('index');
            Route::post('/', [AdminCustomerController::class, 'store'])->name('store');
            Route::get('/{user}', [AdminCustomerController::class, 'show'])->name('show');
            Route::patch('/{user}', [AdminCustomerController::class, 'update'])->name('update');
            Route::patch('/{user}/status', [AdminCustomerController::class, 'updateStatus'])->name('status');
        });

        Route::middleware('permission:mistris.manage')->prefix('mistris')->name('mistris.')->group(function () {
            Route::get('/', [AdminMistriController::class, 'index'])->name('index');
            Route::get('/{user}', [AdminMistriController::class, 'show'])->name('show');
            Route::patch('/{user}', [AdminMistriController::class, 'update'])->name('update');
            Route::patch('/{user}/status', [AdminMistriController::class, 'updateStatus'])->name('status');
        });

        Route::middleware('permission:mistris.verify')->prefix('kyc')->name('kyc.')->group(function () {
            Route::get('/', [AdminKycController::class, 'index'])->name('index');
            Route::get('/{mistriProfile}', [AdminKycController::class, 'show'])->name('show');
            Route::post('/{mistriProfile}/documents', [AdminKycController::class, 'uploadDocument'])->name('documents.store');
            Route::post('/{mistriProfile}/approve', [AdminKycController::class, 'approve'])->name('approve');
            Route::post('/{mistriProfile}/reject', [AdminKycController::class, 'reject'])->name('reject');
            Route::get('/documents/{document}', [AdminKycController::class, 'streamDocument'])->name('documents.show');
        });

        Route::prefix('services')->name('services.')->group(function () {
            Route::middleware('permission:service_categories.manage')->group(function () {
                Route::get('/categories', [AdminServiceCatalogController::class, 'categories'])->name('categories.index');
                Route::post('/categories', [AdminServiceCatalogController::class, 'storeCategory'])->name('categories.store');
            });

            Route::middleware('permission:service_pricing.manage')
                ->patch('/{serviceId}/pricing', [AdminServiceCatalogController::class, 'updatePricing'])
                ->name('pricing.update');

            Route::middleware('permission:services.manage')->group(function () {
                Route::get('/', [AdminServiceCatalogController::class, 'services'])->name('index');
                Route::post('/', [AdminServiceCatalogController::class, 'storeService'])->name('store');
                Route::get('/addons', [AdminServiceCatalogController::class, 'addons'])->name('addons.index');
                Route::get('/faqs', [AdminServiceCatalogController::class, 'faqs'])->name('faqs.index');
            });
        });

        Route::prefix('bookings')->name('bookings.')->group(function () {
            Route::middleware('permission:bookings.view')->group(function () {
                Route::get('/', [AdminBookingController::class, 'index'])->name('index');
                Route::get('/attachments/{attachmentId}', [AdminBookingController::class, 'streamAttachment'])->name('attachments.show');
                Route::get('/{bookingId}', [AdminBookingController::class, 'show'])->name('show');
            });

            Route::middleware('permission:bookings.confirm')->post('/{bookingId}/confirm', [AdminBookingController::class, 'confirm'])->name('confirm');
            Route::middleware('permission:bookings.cancel')->post('/{bookingId}/cancel', [AdminBookingController::class, 'cancel'])->name('cancel');
            Route::middleware('permission:bookings.reassign')->post('/{bookingId}/reassign', [AdminBookingController::class, 'reassign'])->name('reassign');
        });

        Route::prefix('finance')->name('finance.')->group(function () {
            Route::middleware('permission:payments.view')->group(function () {
                Route::get('/payments', [AdminFinanceController::class, 'payments'])->name('payments.index');
                Route::get('/payments/{paymentId}', [AdminFinanceController::class, 'showPayment'])->name('payments.show');
            });
            Route::middleware('permission:payments.manage')->group(function () {
                Route::post('/payments', [AdminFinanceController::class, 'createPayment'])->name('payments.store');
                Route::post('/payments/{paymentId}/fail', [AdminFinanceController::class, 'markFailed'])->name('payments.fail');
                Route::post('/payments/{paymentId}/cancel', [AdminFinanceController::class, 'cancelPayment'])->name('payments.cancel');
            });
            Route::middleware('permission:payments.confirm')
                ->post('/payments/{paymentId}/confirm-cash', [AdminFinanceController::class, 'confirmCashOnService'])
                ->name('payments.confirm-cash');

            Route::middleware('permission:commission.view')
                ->get('/commissions', [AdminFinanceController::class, 'commissions'])
                ->name('commissions.index');
            Route::middleware('permission:commission.manage')
                ->post('/commissions', [AdminFinanceController::class, 'storeCommission'])
                ->name('commissions.store');

            Route::middleware('permission:earnings.view')
                ->get('/earnings', [AdminFinanceController::class, 'earnings'])
                ->name('earnings.index');

            Route::middleware('permission:payouts.view')
                ->get('/payouts', [AdminFinanceController::class, 'payouts'])
                ->name('payouts.index');
            Route::middleware('permission:payouts.manage')->group(function () {
                Route::post('/payouts/{payoutId}/review', [AdminFinanceController::class, 'reviewPayout'])->name('payouts.review');
                Route::post('/payouts/{payoutId}/process', [AdminFinanceController::class, 'processPayout'])->name('payouts.process');
            });

            Route::middleware('permission:refunds.view')
                ->get('/refunds', [AdminFinanceController::class, 'refunds'])
                ->name('refunds.index');
            Route::middleware('permission:refunds.manage')->group(function () {
                Route::post('/payments/{paymentId}/refunds', [AdminFinanceController::class, 'requestRefund'])->name('refunds.store');
                Route::post('/refunds/{refundId}/review', [AdminFinanceController::class, 'reviewRefund'])->name('refunds.review');
                Route::post('/refunds/{refundId}/process', [AdminFinanceController::class, 'processRefund'])->name('refunds.process');
            });

            Route::middleware('permission:financial_reports.view')
                ->get('/reports', [AdminFinanceController::class, 'reports'])
                ->name('reports.index');

            Route::middleware('permission:gateway.manage')->group(function () {
                Route::get('/gateway', [AdminFinanceController::class, 'gateway'])->name('gateway.show');
                Route::put('/gateway', [AdminFinanceController::class, 'updateGateway'])->name('gateway.update');
            });

            Route::middleware('permission:payments.gateway.view')->group(function () {
                Route::get('/gateways', [AdminGatewayController::class, 'index'])->name('gateways.index');
                Route::get('/gateways/history', [AdminGatewayController::class, 'history'])->name('gateways.history');
                Route::get('/webhooks', [AdminGatewayController::class, 'webhooks'])->name('webhooks.index');
            });

            Route::middleware(['permission:payments.gateway.manage', 'throttle:20,1'])->group(function () {
                Route::put('/gateways/{providerKey}', [AdminGatewayController::class, 'update'])->name('gateways.update');
                Route::post('/gateways/history/{historyId}/rollback', [AdminGatewayController::class, 'rollback'])->name('gateways.rollback');
            });

            Route::middleware(['permission:payments.gateway.test', 'throttle:20,1'])
                ->post('/gateways/{providerKey}/test', [AdminGatewayController::class, 'test'])
                ->name('gateways.test');

            Route::middleware(['permission:payments.gateway.activate', 'throttle:20,1'])->group(function () {
                Route::post('/gateways/{providerKey}/activate', [AdminGatewayController::class, 'activate'])->name('gateways.activate');
                Route::post('/gateways/{providerKey}/deactivate', [AdminGatewayController::class, 'deactivate'])->name('gateways.deactivate');
            });

            Route::middleware('permission:financial_settings.manage')->group(function () {
                Route::get('/settings', [AdminFinanceController::class, 'settings'])->name('settings.show');
                Route::put('/settings', [AdminFinanceController::class, 'updateSettings'])->name('settings.update');
            });
        });

        Route::middleware('permission:audit_logs.view')->prefix('audit-logs')->name('audit-logs.')->group(function () {
            Route::get('/activity', [AdminAuditLogController::class, 'activityLogs'])->name('activity.index');
            Route::get('/activity/{id}', [AdminAuditLogController::class, 'showActivityLog'])->name('activity.show');
            Route::get('/auth', [AdminAuditLogController::class, 'authLogs'])->name('auth.index');
            Route::get('/auth/{id}', [AdminAuditLogController::class, 'showAuthLog'])->name('auth.show');
        });

        Route::middleware('permission:auth.settings.manage')->prefix('settings')->name('settings.')->group(function () {
            Route::get('/', [AdminSettingsController::class, 'index'])->name('index');
            Route::put('/general', [AdminSettingsController::class, 'updateGeneral'])->name('general.update');
            Route::put('/booking', [AdminSettingsController::class, 'updateBooking'])->name('booking.update');
            Route::put('/auth-otp', [AdminSettingsController::class, 'updateAuthOtp'])->name('auth-otp.update');
            Route::put('/integrations/{providerKey}', [AdminSettingsController::class, 'updateIntegration'])->name('integrations.update');
        });

        Route::middleware('permission:locations.manage')->prefix('locations')->name('locations.')->group(function () {
            Route::get('/cities', [AdminLocationController::class, 'cities'])->name('cities.index');
            Route::post('/cities', [AdminLocationController::class, 'storeCity'])->name('cities.store');
            Route::put('/cities/{cityId}', [AdminLocationController::class, 'updateCity'])->name('cities.update');
            Route::patch('/cities/{cityId}/toggle-status', [AdminLocationController::class, 'toggleCityStatus'])->name('cities.toggle');
            Route::delete('/cities/{cityId}', [AdminLocationController::class, 'destroyCity'])->name('cities.destroy');

            Route::get('/service-areas', [AdminLocationController::class, 'serviceAreas'])->name('service-areas.index');
            Route::post('/service-areas', [AdminLocationController::class, 'storeServiceArea'])->name('service-areas.store');
            Route::put('/service-areas/{areaId}', [AdminLocationController::class, 'updateServiceArea'])->name('service-areas.update');
            Route::patch('/service-areas/{areaId}/toggle-status', [AdminLocationController::class, 'toggleServiceAreaStatus'])->name('service-areas.toggle');
            Route::delete('/service-areas/{areaId}', [AdminLocationController::class, 'destroyServiceArea'])->name('service-areas.destroy');
        });

        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::middleware('permission:notifications.view')->group(function () {
                Route::get('/', [AdminNotificationController::class, 'index'])->name('index');
                Route::get('/templates', [AdminNotificationController::class, 'templates'])->name('templates.index');
                Route::get('/settings', [AdminNotificationController::class, 'settings'])->name('settings.show');
                Route::get('/{logId}', [AdminNotificationController::class, 'show'])->name('show');
            });

            Route::middleware('permission:notifications.send')->group(function () {
                Route::post('/send', [AdminNotificationController::class, 'send'])->name('send');
                Route::post('/{logId}/retry', [AdminNotificationController::class, 'retry'])->name('retry');
            });

            Route::middleware('permission:notifications.templates.manage')->group(function () {
                Route::post('/templates', [AdminNotificationController::class, 'storeTemplate'])->name('templates.store');
                Route::delete('/templates/{templateId}', [AdminNotificationController::class, 'destroyTemplate'])->name('templates.destroy');
            });

            Route::middleware('permission:notifications.settings.manage')
                ->put('/settings', [AdminNotificationController::class, 'updateSettings'])
                ->name('settings.update');
        });

        Route::prefix('reviews')->name('reviews.')->group(function () {
            Route::middleware('permission:reviews.view|reviews.manage')->group(function () {
                Route::get('/', [AdminReviewController::class, 'index'])->name('index');
                Route::get('/analytics', [AdminReviewController::class, 'analytics'])->name('analytics');
                Route::get('/history', [AdminReviewController::class, 'history'])->name('history');
                Route::get('/{reviewId}', [AdminReviewController::class, 'show'])->name('show');
            });

            Route::middleware('permission:reviews.moderate|reviews.manage')
                ->post('/{reviewId}/moderate', [AdminReviewController::class, 'moderate'])
                ->name('moderate');
        });

        Route::prefix('support')->name('support.')->group(function () {
            Route::middleware('permission:support.view|support.manage')->group(function () {
                Route::get('/', [AdminSupportController::class, 'index'])->name('index');
                Route::get('/analytics', [AdminSupportController::class, 'analytics'])->name('analytics');
                Route::get('/attachments/{attachmentId}', [AdminSupportController::class, 'streamAttachment'])->name('attachment');
                Route::get('/{ticketId}', [AdminSupportController::class, 'show'])->name('show');
            });
            Route::middleware('permission:support.assign')
                ->post('/{ticketId}/assign', [AdminSupportController::class, 'assign'])
                ->name('assign');
            Route::middleware('permission:support.escalate')
                ->post('/{ticketId}/escalate', [AdminSupportController::class, 'escalate'])
                ->name('escalate');
            Route::middleware('permission:support.manage')->group(function () {
                Route::post('/{ticketId}/status', [AdminSupportController::class, 'updateStatus'])->name('status');
                Route::post('/{ticketId}/priority', [AdminSupportController::class, 'updatePriority'])->name('priority');
                Route::post('/{ticketId}/reply', [AdminSupportController::class, 'reply'])->name('reply');
            });
        });

        Route::prefix('offers')->name('offers.')->group(function () {
            Route::middleware('permission:offers.view|offers.manage')->group(function () {
                Route::get('/', [AdminOfferController::class, 'offers'])->name('index');
                Route::get('/redemptions', [AdminOfferController::class, 'redemptions'])->name('redemptions');
                Route::get('/campaigns', [AdminOfferController::class, 'campaigns'])->name('campaigns.index');
                Route::get('/banners', [AdminOfferController::class, 'banners'])->name('banners.index');
                Route::get('/analytics', [AdminOfferController::class, 'analytics'])->name('analytics');
            });

            Route::middleware('permission:offers.manage')->group(function () {
                Route::post('/', [AdminOfferController::class, 'storeOffer'])->name('store');
                Route::put('/{offerId}', [AdminOfferController::class, 'updateOffer'])->name('update');
                Route::patch('/{offerId}/toggle-status', [AdminOfferController::class, 'toggleOffer'])->name('toggle');
            });

            Route::middleware('permission:campaigns.manage|offers.manage')->group(function () {
                Route::post('/campaigns', [AdminOfferController::class, 'storeCampaign'])->name('campaigns.store');
                Route::post('/campaigns/{campaignId}/dispatch', [AdminOfferController::class, 'dispatchCampaign'])->name('campaigns.dispatch');
            });

            Route::middleware('permission:banners.manage|offers.manage')
                ->post('/banners', [AdminOfferController::class, 'storeBanner'])
                ->name('banners.store');
        });

        Route::prefix('subscriptions')->name('subscriptions.')->group(function () {
            Route::middleware('permission:subscriptions.view|subscriptions.manage')->group(function () {
                Route::get('/', [AdminSubscriptionController::class, 'subscriptions'])->name('index');
                Route::get('/plans', [AdminSubscriptionController::class, 'plans'])->name('plans.index');
                Route::get('/plans/{planId}', [AdminSubscriptionController::class, 'showPlan'])->name('plans.show');
                Route::get('/payments', [AdminSubscriptionController::class, 'payments'])->name('payments');
                Route::get('/analytics', [AdminSubscriptionController::class, 'analytics'])->name('analytics');
                Route::get('/settings', [AdminSubscriptionController::class, 'settings'])->name('settings.show');
                Route::get('/{subscriptionId}', [AdminSubscriptionController::class, 'showSubscription'])->name('show');
            });

            Route::middleware('permission:subscriptions.plans.manage|subscriptions.manage')->group(function () {
                Route::post('/plans', [AdminSubscriptionController::class, 'storePlan'])->name('plans.store');
                Route::put('/plans/{planId}', [AdminSubscriptionController::class, 'updatePlan'])->name('plans.update');
                Route::patch('/plans/{planId}/toggle-status', [AdminSubscriptionController::class, 'togglePlan'])->name('plans.toggle');
                Route::delete('/plans/{planId}', [AdminSubscriptionController::class, 'destroyPlan'])->name('plans.destroy');
            });

            Route::middleware('permission:subscriptions.activate_manual|subscriptions.manage')->group(function () {
                Route::post('/manual-activate', [AdminSubscriptionController::class, 'manualActivate'])->name('manual-activate');
                Route::post('/{subscriptionId}/manual-deactivate', [AdminSubscriptionController::class, 'manualDeactivate'])->name('manual-deactivate');
            });

            Route::middleware('permission:subscriptions.settings.manage|subscriptions.manage')
                ->put('/settings', [AdminSubscriptionController::class, 'updateSettings'])
                ->name('settings.update');
        });

        Route::prefix('reports')->name('reports.')->group(function () {
            Route::middleware('permission:reports.view')->group(function () {
                Route::get('/overview', [AdminReportController::class, 'overview'])->name('overview');
                Route::get('/bookings', [AdminReportController::class, 'bookings'])->name('bookings');
                Route::get('/revenue', [AdminReportController::class, 'revenue'])->name('revenue');
                Route::get('/customers', [AdminReportController::class, 'customers'])->name('customers');
                Route::get('/mistris', [AdminReportController::class, 'mistris'])->name('mistris');
                Route::get('/services', [AdminReportController::class, 'services'])->name('services');
                Route::get('/payments', [AdminReportController::class, 'payments'])->name('payments');
                Route::get('/subscriptions', [AdminReportController::class, 'subscriptions'])->name('subscriptions');
                Route::get('/offers', [AdminReportController::class, 'offers'])->name('offers');
                Route::get('/support-reviews', [AdminReportController::class, 'supportReviews'])->name('support-reviews');
            });

            Route::middleware('permission:reports.export')
                ->get('/export', [AdminReportController::class, 'exportCsv'])
                ->name('export');
        });

        Route::prefix('website')->name('website.')->group(function () {
            Route::middleware('permission:website.view|website.manage')->group(function () {
                Route::get('/dashboard', [AdminWebsiteController::class, 'dashboard'])->name('dashboard');
                Route::get('/pages', [AdminWebsiteController::class, 'pages'])->name('pages.index');
                Route::get('/homepage', [AdminWebsiteController::class, 'homepageSections'])->name('homepage.index');
                Route::get('/navigation', [AdminWebsiteController::class, 'navigation'])->name('navigation.index');
                Route::get('/inquiries', [AdminWebsiteController::class, 'inquiries'])->name('inquiries.index');
            });

            Route::middleware('permission:website.manage')->group(function () {
                Route::post('/pages', [AdminWebsiteController::class, 'storePage'])->name('pages.store');
                Route::put('/pages/{pageId}', [AdminWebsiteController::class, 'updatePage'])->name('pages.update');
                Route::delete('/pages/{pageId}', [AdminWebsiteController::class, 'destroyPage'])->name('pages.destroy');
                Route::put('/homepage/{sectionId}', [AdminWebsiteController::class, 'updateHomepageSection'])->name('homepage.update');
                Route::post('/navigation', [AdminWebsiteController::class, 'storeNavigation'])->name('navigation.store');
                Route::patch('/testimonials/{reviewId}', [AdminWebsiteController::class, 'updateTestimonial'])->name('testimonials.update');
            });

            Route::middleware('permission:website.publish|website.manage')
                ->post('/pages/{pageId}/publish', [AdminWebsiteController::class, 'publishPage'])
                ->name('pages.publish');

            Route::middleware('permission:website.media.manage|website.manage')->group(function () {
                Route::post('/media', [AdminWebsiteController::class, 'uploadMedia'])->name('media.store');
                Route::delete('/media/{assetId}', [AdminWebsiteController::class, 'destroyMedia'])->name('media.destroy');
            });

            Route::middleware('permission:website.inquiries.manage|website.manage')
                ->patch('/inquiries/{inquiryId}', [AdminWebsiteController::class, 'updateInquiry'])
                ->name('inquiries.update');
        });

        Route::prefix('maintenance')->name('maintenance.')->group(function () {
            Route::middleware('permission:system.health.view|maintenance.view')
                ->get('/health', [AdminMaintenanceController::class, 'health'])
                ->name('health');

            Route::middleware('permission:maintenance.view')->group(function () {
                Route::get('/storage', [AdminMaintenanceController::class, 'storage'])->name('storage');
                Route::get('/schedule', [AdminMaintenanceController::class, 'schedule'])->name('schedule.show');
                Route::get('/status', [AdminMaintenanceController::class, 'maintenanceStatus'])->name('status');
            });

            Route::middleware('permission:maintenance.manage')->group(function () {
                Route::post('/storage/cleanup-temp', [AdminMaintenanceController::class, 'cleanupTemp'])->name('storage.cleanup');
                Route::put('/schedule', [AdminMaintenanceController::class, 'updateSchedule'])->name('schedule.update');
                Route::put('/status', [AdminMaintenanceController::class, 'updateMaintenance'])->name('status.update');
            });

            Route::middleware('permission:backups.view')
                ->get('/backups', [AdminMaintenanceController::class, 'backups'])
                ->name('backups.index');

            Route::middleware('permission:backups.create')->group(function () {
                Route::post('/backups/database', [AdminMaintenanceController::class, 'createDatabaseBackup'])->name('backups.database');
                Route::post('/backups/files', [AdminMaintenanceController::class, 'createFileBackup'])->name('backups.files');
                Route::post('/backups/{backupId}/verify', [AdminMaintenanceController::class, 'verifyBackup'])->name('backups.verify');
            });

            Route::middleware('permission:backups.download')
                ->get('/backups/{backupId}/download', [AdminMaintenanceController::class, 'downloadBackup'])
                ->name('backups.download');

            Route::middleware('permission:backups.delete')
                ->delete('/backups/{backupId}', [AdminMaintenanceController::class, 'deleteBackup'])
                ->name('backups.delete');

            Route::middleware('permission:backups.restore')
                ->post('/backups/{backupId}/restore', [AdminMaintenanceController::class, 'restoreBackup'])
                ->name('backups.restore');
        });
    });
