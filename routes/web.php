<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\BookingAttachmentController;
use App\Http\Controllers\Admin\KycDocumentController;
use App\Http\Controllers\Admin\SupportAttachmentController;
use App\Http\Controllers\Api\V1\Admin\AdminMaintenanceController;
use App\Http\Controllers\Api\V1\Admin\AdminReportController;
use App\Http\Controllers\PublicWebsiteController;
use App\Models\Booking;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\Service;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicWebsiteController::class, 'home'])->name('website.home');
Route::get('/services', [PublicWebsiteController::class, 'services'])->name('website.services');
Route::get('/offers', [PublicWebsiteController::class, 'offers'])->name('website.offers');
Route::get('/services/{service:slug}/mistris', [PublicWebsiteController::class, 'serviceMistris'])->name('website.services.mistris');
Route::get('/services/{service:slug}/book/{mistriSlug}', [PublicWebsiteController::class, 'bookMistri'])->name('website.services.book');
Route::get('/services/{slug}', [PublicWebsiteController::class, 'showService'])->name('website.services.show');
Route::get('/mistris/{mistriSlug}', [PublicWebsiteController::class, 'mistriProfile'])->name('website.mistris.show');
Route::get('/pages/{slug}', [PublicWebsiteController::class, 'redirectLegacyPage'])
    ->where('slug', '[a-z0-9-]+')
    ->name('website.page.legacy');
Route::get('/contact', [PublicWebsiteController::class, 'contact'])->name('website.contact');
Route::post('/contact', [PublicWebsiteController::class, 'submitContact'])->middleware('throttle:5,1')->name('website.contact.submit');
Route::post('/website/location', [PublicWebsiteController::class, 'saveLocation'])->middleware('throttle:30,1')->name('website.location.save');
Route::get('/sitemap.xml', [PublicWebsiteController::class, 'sitemap'])->name('website.sitemap');
Route::get('/robots.txt', [PublicWebsiteController::class, 'robots'])->name('website.robots');

Route::get('/login', fn () => view('website.login'))->middleware('guest')->name('login');
Route::get('/register', fn () => view('website.register'))->middleware('guest')->name('register');
Route::get('/customer/webview/restore', [\App\Http\Controllers\Api\V1\Customer\CustomerWebViewSessionController::class, 'restore'])
    ->middleware('throttle:20,1')
    ->name('customer.webview.restore');
Route::post('/logout', function (\Illuminate\Http\Request $request) {
    $userId = \Illuminate\Support\Facades\Auth::id();
    $tokenId = $request->hasSession() ? $request->session()->get('webview_sanctum_token_id') : null;
    $deviceId = $request->hasSession() ? $request->session()->get('webview_device_id') : null;
    if ($userId && $tokenId) {
        \Laravel\Sanctum\PersonalAccessToken::query()
            ->whereKey((int) $tokenId)
            ->where('tokenable_id', (int) $userId)
            ->where('tokenable_type', \App\Models\User::class)
            ->delete();
    }
    if ($userId && is_string($deviceId) && trim($deviceId) !== '') {
        $trimmedDeviceId = trim($deviceId);
        \Laravel\Sanctum\PersonalAccessToken::query()
            ->where('tokenable_id', (int) $userId)
            ->where('tokenable_type', \App\Models\User::class)
            ->where('name', 'android-webview:'.$trimmedDeviceId)
            ->delete();

        \App\Models\UserDevice::query()
            ->where('user_id', (int) $userId)
            ->where('device_id', $trimmedDeviceId)
            ->where('platform', \App\Enums\DevicePlatform::Android->value)
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'revoked_at' => now(),
                'revocation_reason' => 'Customer WebView logout',
            ]);
    }

    \Illuminate\Support\Facades\Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('website.home');
})->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/dashboard', fn () => view('customer.dashboard'))->name('dashboard');
    Route::post('/webview/native-exchange', [\App\Http\Controllers\Api\V1\Customer\CustomerWebViewSessionController::class, 'issueNativeExchange'])
        ->middleware('throttle:15,1')
        ->name('webview.native-exchange');
    Route::get('/bookings/{booking}', [PublicWebsiteController::class, 'customerBookingShow'])->name('bookings.show');
    Route::post('/bookings/{booking}/refresh-otp', [PublicWebsiteController::class, 'customerRefreshBookingOtp'])->name('bookings.refresh-otp');
    Route::get('/profile', fn () => view('customer.profile'))->name('profile');
    Route::get('/addresses', fn () => view('customer.addresses'))->name('addresses');
    Route::get('/addresses/{address}/door-image', [PublicWebsiteController::class, 'customerAddressDoorImage'])->name('addresses.door-image');
    Route::get('/payments', fn () => view('customer.payments'))->name('payments');
    Route::get('/safety-complaints', fn () => view('customer.safety-complaints'))->name('safety-complaints');
    Route::get('/safety-complaints/attachments/{attachment}', function (\App\Models\SupportTicketAttachment $attachment, \App\Services\Admin\SupportManagementService $supportService) {
        return $supportService->streamAttachment(auth()->user(), (int) $attachment->id);
    })->name('safety-complaints.attachment');
});

Route::get('/my-profile/edit', fn () => view('customer.profile-edit'))
    ->middleware(['auth', 'role:customer'])
    ->name('customer.profile.edit');

Route::get('/subscriptions', fn () => view('customer.subscriptions'))
    ->middleware(['auth', 'role:customer'])
    ->name('customer.subscriptions');

Route::middleware(['auth', 'role:mistri'])->prefix('mistri')->name('mistri.')->group(function () {
    Route::get('/dashboard', fn () => view('mistri.dashboard'))->name('dashboard');
});

Route::prefix('partner')->name('partner.')->group(function () {
    Route::get('/', function () {
        $user = auth()->user();
        if (! $user || ! $user->hasRole('mistri')) {
            return view('partner.landing');
        }

        $profile = $user->mistriProfile;
        if (! $profile) {
            return redirect()->route('partner.onboarding');
        }

        $appStatus = $profile->effectiveApplicationStatus();
        if ($appStatus->isIncomplete()) {
            return redirect()->route('partner.onboarding');
        }

        if ($appStatus === \App\Enums\PartnerApplicationStatus::Approved) {
            return redirect()->route('partner.dashboard');
        }

        return redirect()->route('partner.status');
    })->name('landing');
    Route::get('/register', fn () => view('partner.register'))->name('register');
    Route::get('/login', fn () => view('partner.login'))->middleware('guest')->name('login');
    Route::post('/logout', function (\Illuminate\Http\Request $request) {
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('partner.landing');
    })->middleware('auth')->name('logout');

    Route::middleware(['auth', 'role:mistri'])->group(function () {
        Route::get('/status', function () {
            $user = auth()->user();
            $profile = $user?->mistriProfile;
            if (! $profile) {
                return redirect()->route('partner.onboarding');
            }

            $appStatus = $profile->effectiveApplicationStatus();
            if ($appStatus->isIncomplete()) {
                return redirect()->route('partner.onboarding');
            }

            if ($appStatus === \App\Enums\PartnerApplicationStatus::Approved) {
                return redirect()->route('partner.dashboard');
            }

            return view('partner.status', [
                'profile' => $profile,
                'applicationStatus' => $appStatus,
            ]);
        })->name('status');
        Route::get('/onboarding', \App\Livewire\Partner\Onboarding::class)->name('onboarding');
        Route::get('/dashboard', \App\Livewire\Partner\Dashboard::class)->name('dashboard');
        Route::get('/profile', \App\Livewire\Partner\Profile::class)->name('profile');
        Route::get('/profile/edit', \App\Livewire\Partner\Profile::class)->name('profile.edit');
        Route::get('/bank-details', \App\Livewire\Partner\BankDetails::class)->name('bank-details');
        Route::get('/kyc', \App\Livewire\Partner\Kyc::class)->name('kyc');
        Route::get('/kyc/documents/{document}', function (\App\Models\MistriDocument $document, \App\Services\Admin\KycManagementService $kycService) {
            $user = auth()->user();
            abort_unless($user && $user->mistriProfile && (int) $document->mistri_profile_id === (int) $user->mistriProfile->id, 403);

            return $kycService->streamDocument($user, $document->id, request()->boolean('download'));
        })->name('kyc.document');
        Route::get('/services', \App\Livewire\Partner\Services::class)->name('services');
        Route::get('/pricing', \App\Livewire\Partner\Pricing::class)->name('pricing');
        Route::get('/areas', \App\Livewire\Partner\Areas::class)->name('areas');
        Route::get('/availability', \App\Livewire\Partner\Availability::class)->name('availability');
        Route::get('/bookings', \App\Livewire\Partner\Bookings::class)->name('bookings');
        Route::get('/wallet', \App\Livewire\Partner\Wallet::class)->name('wallet');
        Route::get('/subscription', \App\Livewire\Partner\Subscription::class)->name('subscription');
        Route::get('/earnings', \App\Livewire\Partner\Earnings::class)->name('earnings');
        Route::get('/payouts', \App\Livewire\Partner\Payouts::class)->name('payouts');
        Route::get('/reviews', \App\Livewire\Partner\Reviews::class)->name('reviews');
        Route::get('/notifications', \App\Livewire\Partner\Notifications::class)->name('notifications');
        Route::get('/support', \App\Livewire\Partner\Support::class)->name('support');
        Route::get('/safety-complaints', \App\Livewire\Partner\SafetyComplaints::class)->name('safety-complaints');
        Route::get('/safety-complaints/attachments/{attachment}', function (\App\Models\SupportTicketAttachment $attachment, \App\Services\Admin\SupportManagementService $supportService) {
            return $supportService->streamAttachment(auth()->user(), (int) $attachment->id);
        })->name('safety-complaints.attachment');
    });
});

Route::prefix('md-control-center')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])
        ->name('login');

    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:admin-login')
        ->name('login.attempt');

    Route::middleware('admin.active')
        ->get('/', function () {
            return view('admin.dashboard');
        })
        ->name('dashboard');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('admin.active')->group(function () {

        Route::get('/staff', function () {
            return view('admin.staff.index');
        })->middleware('permission:users.manage')->name('staff.index');

        Route::get('/roles', function () {
            return view('admin.roles.index');
        })->middleware('permission:roles.manage')->name('roles.index');

        Route::middleware('permission:customers.manage')->prefix('customers')->name('customers.')->group(function () {
            Route::get('/', fn () => view('admin.customers.index'))->name('index');
            Route::get('/{user}', fn (User $user) => view('admin.customers.show', ['user' => $user]))->name('show');
        });

        Route::middleware('permission:mistris.manage')->prefix('mistris')->name('mistris.')->group(function () {
            Route::get('/', fn () => view('admin.mistris.index'))->name('index');
            Route::get('/categories', fn () => view('admin.mistris.categories'))->name('categories');
            Route::get('/skills', fn () => view('admin.mistris.skills'))->name('skills');
            Route::get('/availability', fn () => view('admin.mistris.availability'))->name('availability');
            Route::get('/service-areas', fn () => view('admin.mistris.service-areas'))->name('service-areas');
            Route::get('/performance', fn () => view('admin.mistris.performance'))->name('performance');
            Route::get('/archived', fn () => view('admin.mistris.archived'))->name('archived');
            Route::get('/archived/{userId}', fn (int $userId) => view('admin.mistris.archived-show', ['userId' => $userId]))->whereNumber('userId')->name('archived.show');
            Route::get('/{user}', fn (User $user) => view('admin.mistris.show', ['user' => $user]))->name('show');
        });

        Route::middleware('permission:mistris.verify')->prefix('kyc')->name('kyc.')->group(function () {
            Route::get('/', fn () => view('admin.kyc.index'))->name('index');
            Route::get('/{mistriProfile}', fn (MistriProfile $mistriProfile) => view('admin.kyc.show', ['mistriProfile' => $mistriProfile]))->name('show');
            Route::get('/documents/{document}', [KycDocumentController::class, 'show'])->name('document');
        });

        Route::prefix('services')->name('services.')->group(function () {
            Route::middleware('permission:service_categories.manage')->group(function () {
                Route::get('/categories', fn () => view('admin.services.categories'))->name('categories');
                Route::get('/subcategories', fn () => view('admin.services.subcategories'))->name('subcategories');
            });

            Route::middleware('permission:service_pricing.manage')
                ->get('/pricing', fn () => view('admin.services.pricing'))
                ->name('pricing');

            Route::middleware('permission:services.manage')->group(function () {
                Route::get('/', fn () => view('admin.services.index'))->name('index');
                Route::get('/addons', fn () => view('admin.services.addons'))->name('addons');
                Route::get('/faqs', fn () => view('admin.services.faqs'))->name('faqs');
                Route::get('/{service}', fn (Service $service) => view('admin.services.show', ['service' => $service]))->name('show');
            });
        });

        Route::prefix('bookings')->name('bookings.')->group(function () {
            Route::middleware('permission:bookings.history.view')
                ->get('/assignments', fn () => view('admin.bookings.assignments'))
                ->name('assignments');

            Route::middleware('permission:bookings.view')->group(function () {
                Route::get('/', fn () => view('admin.bookings.index'))->name('index');
                Route::get('/attachments/{attachment}', [BookingAttachmentController::class, 'show'])->name('attachment');
                Route::get('/{booking}', fn (Booking $booking) => view('admin.bookings.show', ['booking' => $booking]))->name('show');
            });
        });

        Route::prefix('finance')->name('finance.')->group(function () {
            Route::middleware('permission:payments.view')->group(function () {
                Route::get('/transactions', fn () => view('admin.finance.transactions'))->name('transactions');
                Route::get('/payments', fn () => view('admin.finance.payments'))->name('payments.index');
                Route::get('/payments/{payment}', fn (Payment $payment) => view('admin.finance.show', ['payment' => $payment]))->name('payments.show');
                Route::get('/cash-on-service', fn () => view('admin.finance.cash-on-service'))->name('cash-on-service');
            });

            Route::middleware('permission:payments.gateway.view|gateway.manage')
                ->get('/gateway', fn () => view('admin.finance.gateway'))
                ->name('gateway');

            Route::middleware('permission:earnings.view')
                ->get('/earnings', fn () => view('admin.finance.earnings'))
                ->name('earnings');

            Route::middleware('permission:commission.view')
                ->get('/commissions', fn () => view('admin.finance.commissions'))
                ->name('commissions');

            Route::middleware('permission:payments.view|payments.manage')
                ->get('/wallets', fn () => view('admin.finance.wallets'))
                ->name('wallets.index');

            Route::middleware('permission:payouts.view')
                ->get('/payouts', fn () => view('admin.finance.payouts'))
                ->name('payouts');

            Route::middleware('permission:refunds.view')
                ->get('/refunds', fn () => view('admin.finance.refunds'))
                ->name('refunds');

            Route::middleware('permission:financial_reports.view')
                ->get('/reports', fn () => view('admin.finance.reports'))
                ->name('reports');

            Route::middleware('permission:financial_settings.manage')
                ->get('/settings', fn () => view('admin.finance.settings'))
                ->name('settings');
        });

        Route::middleware('permission:audit_logs.view')
            ->get('/audit-logs', fn () => view('admin.audit-logs.index'))
            ->name('audit-logs.index');

        Route::middleware('permission:auth.settings.manage')
            ->get('/settings', fn () => view('admin.settings.index'))
            ->name('settings.index');

        Route::middleware('permission:locations.manage')->prefix('locations')->name('locations.')->group(function () {
            Route::get('/cities', fn () => view('admin.locations.cities'))->name('cities');
            Route::get('/service-areas', fn () => view('admin.locations.service-areas'))->name('service-areas');
        });

        Route::middleware('permission:notifications.view')
            ->get('/notifications', fn () => view('admin.notifications.index'))
            ->name('notifications.index');

        Route::middleware('permission:reviews.view|reviews.manage')
            ->get('/reviews', fn () => view('admin.reviews.index'))
            ->name('reviews.index');

        Route::middleware('permission:support.view|support.manage')->prefix('support')->name('support.')->group(function () {
            Route::get('/', fn () => view('admin.support.index'))->name('index');
            Route::get('/attachments/{attachment}', [SupportAttachmentController::class, 'show'])->name('attachment');
            Route::get('/{ticket}', fn (SupportTicket $ticket) => view('admin.support.show', ['ticket' => $ticket]))->name('show');
        });

        Route::middleware('permission:offers.view|offers.manage')
            ->get('/offers', fn () => view('admin.offers.index'))
            ->name('offers.index');

        Route::middleware('permission:subscriptions.view|subscriptions.manage')
            ->get('/subscriptions', fn () => view('admin.subscriptions.index'))
            ->name('subscriptions.index');

        Route::middleware('permission:reports.view')
            ->get('/reports', fn () => view('admin.reports.index'))
            ->name('reports.index');

        Route::middleware('permission:reports.export')
            ->get('/reports/export', [AdminReportController::class, 'exportCsv'])
            ->name('reports.export');

        Route::middleware('permission:website.view|website.manage')
            ->get('/website', fn () => view('admin.website.index'))
            ->name('website.index');

        Route::middleware('permission:maintenance.view|backups.view|system.health.view')
            ->get('/maintenance', fn () => view('admin.maintenance.index'))
            ->name('maintenance.index');

        Route::middleware('permission:backups.download')
            ->get('/maintenance/backups/{backupId}/download', [AdminMaintenanceController::class, 'downloadBackup'])
            ->name('maintenance.backups.download');

        Route::post('/logout', [AdminAuthController::class, 'logout'])
            ->name('logout');
    });
});

Route::get('/{slug}', [PublicWebsiteController::class, 'page'])
    ->where('slug', '^(?!(?:admin|md-control-center|customer|mistri|partner|services|mistris|offers|pages|contact|login|register|logout|api|up|livewire|storage|build|sanctum|sitemap\.xml|robots\.txt)$)[a-z0-9-]+$')
    ->name('website.page');
