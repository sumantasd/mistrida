<?php

namespace App\Livewire\Admin\Settings;

use App\Services\Admin\SystemSettingsService;
use App\Services\Admin\WebsiteCmsService;
use App\Services\BusinessContactService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    #[Url(as: 'tab')]
    public string $activeTab = 'general';

    // General
    public string $platformName = '';
    public string $supportEmail = '';
    public string $supportPhone = '';
    public string $businessAddress = '';
    public string $defaultCurrency = 'INR';
    public string $timezone = 'Asia/Kolkata';
    public string $dateFormat = 'd M Y';
    public string $timeFormat = 'h:i A';

    // Booking
    public int $responseTimeoutMinutes = 60;
    public int $cancellationWindowMinutes = 30;
    public bool $allowCustomerCancellation = true;
    public int $maxAdvanceBookingDays = 30;
    public bool $autoExpirePending = true;

    // Auth & OTP
    public bool $passwordLoginEnabled = true;
    public bool $otpEnabled = false;
    public bool $whatsappOtpEnabled = false;
    public bool $firebaseOtpEnabled = false;
    public bool $msg91OtpEnabled = false;
    public string $defaultOtpProvider = '';
    public string $activeOtpProvider = 'development';
    public bool $developmentMode = true;
    public int $otpLength = 6;
    public int $expirySeconds = 300;
    public int $resendCooldownSeconds = 60;
    public int $maxAttempts = 5;
    public int $rateLimitPerHour = 5;

    /** @var array<string, array<string, mixed>> */
    public array $authProvidersOverview = [];

    /** @var array<string, array<string, mixed>> */
    public array $authProviderForms = [];

    // Integrations
    /** @var array<string, array<string, mixed>> */
    public array $integrationForms = [];

    /** @var array<string, mixed> */
    public array $integrationsOverview = [];

    // Social Media Settings
    /** @var array<string, array{platform: string, name: string, url: string, enabled: bool}> */
    public array $socialForms = [];

    // Global Business Information
    public string $businessName = '';
    public string $phoneCountryCode = '+91';
    public string $phoneNumber = '';
    public string $businessEmail = '';
    public string $addressLine = '';
    public string $areaLocality = '';
    public string $city = '';
    public string $district = '';
    public string $state = '';
    public string $country = '';
    public string $pinCode = '';
    public string $websiteUrl = '';
    public bool $editingBusinessInfo = false;
    public bool $confirmBusinessInfoSave = false;

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(SystemSettingsService $service): void
    {
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        if (! in_array($this->activeTab, ['general', 'business_info', 'social_media', 'booking', 'auth_otp', 'integrations'], true)) {
            $this->activeTab = 'general';
        }

        $this->loadAll($service);
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['general', 'business_info', 'social_media', 'booking', 'auth_otp', 'integrations'], true) ? $tab : 'general';
        $this->resetMessages();
    }

    public function startEditBusinessInfo(): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);
        $this->editingBusinessInfo = true;
        $this->confirmBusinessInfoSave = false;
    }

    public function cancelEditBusinessInfo(SystemSettingsService $service): void
    {
        $this->resetMessages();
        $this->editingBusinessInfo = false;
        $this->confirmBusinessInfoSave = false;
        $this->loadAll($service);
    }

    public function resetBusinessInfoToSaved(SystemSettingsService $service): void
    {
        $this->resetMessages();
        $this->confirmBusinessInfoSave = false;
        $this->loadAll($service);
        $this->flashMessage = 'Form reset to currently saved business contact values.';
    }

    public function saveBusinessInfo(BusinessContactService $contactService, SystemSettingsService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        if (! $this->confirmBusinessInfoSave) {
            $this->errorMessage = 'Please confirm that updating global business contact details will reflect across the website and legal pages.';

            return;
        }

        try {
            $contactService->update([
                'business_name' => $this->businessName,
                'phone_country_code' => $this->phoneCountryCode,
                'phone_number' => $this->phoneNumber,
                'email' => $this->businessEmail,
                'address_line' => $this->addressLine,
                'area_locality' => $this->areaLocality,
                'city' => $this->city,
                'district' => $this->district,
                'state' => $this->state,
                'country' => $this->country,
                'pin_code' => $this->pinCode,
                'website_url' => $this->websiteUrl,
            ], auth()->user());

            $this->editingBusinessInfo = false;
            $this->confirmBusinessInfoSave = false;
            $this->loadAll($service);
            $this->flashMessage = 'Global business contact information updated and cache refreshed across the platform.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function saveSocialMedia(WebsiteCmsService $cmsService, SystemSettingsService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        $rules = [];
        foreach (array_keys(WebsiteCmsService::SOCIAL_PLATFORMS) as $platform) {
            $rules["socialForms.{$platform}.url"] = ['nullable', 'url', 'max:500'];
            $rules["socialForms.{$platform}.enabled"] = ['boolean'];
        }
        $this->validate($rules);

        try {
            $cmsService->saveSocialMediaSettings($this->socialForms, auth()->user());
            $this->loadAll($service);
            $this->flashMessage = 'Global social media settings updated and reflected across the website.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function saveGeneral(SystemSettingsService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        $this->validate([
            'platformName' => ['required', 'string', 'max:120'],
            'supportEmail' => ['required', 'email', 'max:150'],
            'supportPhone' => ['required', 'string', 'max:30'],
            'businessAddress' => ['required', 'string', 'max:500'],
            'defaultCurrency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'timezone:all'],
            'dateFormat' => ['required', 'string', 'max:30'],
            'timeFormat' => ['required', 'string', 'max:30'],
        ]);

        $service->updateGeneralSettings([
            'platform_name' => $this->platformName,
            'support_email' => $this->supportEmail,
            'support_phone' => $this->supportPhone,
            'business_address' => $this->businessAddress,
            'default_currency' => $this->defaultCurrency,
            'timezone' => $this->timezone,
            'date_format' => $this->dateFormat,
            'time_format' => $this->timeFormat,
        ], auth()->user());

        $this->loadAll($service);
        $this->flashMessage = 'General platform settings saved.';
    }

    public function saveBooking(SystemSettingsService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        $this->validate([
            'responseTimeoutMinutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'cancellationWindowMinutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'maxAdvanceBookingDays' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $service->updateBookingSettings([
            'response_timeout_minutes' => $this->responseTimeoutMinutes,
            'cancellation_window_minutes' => $this->cancellationWindowMinutes,
            'allow_customer_cancellation' => $this->allowCustomerCancellation,
            'max_advance_booking_days' => $this->maxAdvanceBookingDays,
            'auto_expire_pending' => $this->autoExpirePending,
        ], auth()->user());

        $this->loadAll($service);
        $this->flashMessage = 'Booking settings saved and applied to BookingSettingsService.';
    }

    public function saveAuthOtp(SystemSettingsService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        $this->validate([
            'defaultOtpProvider' => ['nullable', 'in:,whatsapp,firebase,msg91'],
            'activeOtpProvider' => ['required', 'in:development,whatsapp,sms'],
            'otpLength' => ['required', 'integer', 'min:4', 'max:8'],
            'expirySeconds' => ['required', 'integer', 'min:60', 'max:1800'],
            'resendCooldownSeconds' => ['required', 'integer', 'min:15', 'max:600'],
            'maxAttempts' => ['required', 'integer', 'min:1', 'max:10'],
            'rateLimitPerHour' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        try {
            $service->updateAuthOtpSettings([
                'password_login_enabled' => $this->passwordLoginEnabled,
                'otp_enabled' => $this->otpEnabled,
                'whatsapp_otp_enabled' => $this->whatsappOtpEnabled,
                'firebase_otp_enabled' => $this->firebaseOtpEnabled,
                'msg91_otp_enabled' => $this->msg91OtpEnabled,
                'default_otp_provider' => $this->defaultOtpProvider !== '' ? $this->defaultOtpProvider : null,
                'active_provider' => $this->activeOtpProvider,
                'development_mode' => $this->developmentMode,
                'otp_length' => $this->otpLength,
                'expiry_seconds' => $this->expirySeconds,
                'resend_cooldown_seconds' => $this->resendCooldownSeconds,
                'max_attempts' => $this->maxAttempts,
                'rate_limit_per_hour' => $this->rateLimitPerHour,
            ], auth()->user());

            $this->loadAll($service);
            $this->flashMessage = 'Authentication & OTP settings saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function saveAuthProvider(string $providerKey, SystemSettingsService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        try {
            $payload = $this->authProviderForms[$providerKey] ?? [];
            $service->saveAuthProviderConfig($providerKey, $payload, auth()->user());

            foreach (SystemSettingsService::AUTH_PROVIDERS[$providerKey]['secret_fields'] ?? [] as $secretField) {
                $this->authProviderForms[$providerKey][$secretField] = '';
            }

            $this->loadAll($service);
            $this->flashMessage = (SystemSettingsService::AUTH_PROVIDERS[$providerKey]['label'] ?? $providerKey).' credentials saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function saveIntegration(string $providerKey, SystemSettingsService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        try {
            $payload = $this->integrationForms[$providerKey] ?? [];
            $service->updateIntegration($providerKey, $payload, auth()->user());

            // Clear secret inputs after save so plaintext never stays in Livewire state.
            foreach ($this->integrationForms[$providerKey] as $field => $val) {
                if (! in_array($field, ['is_enabled', 'environment'], true)) {
                    $this->integrationForms[$providerKey][$field] = '';
                }
            }

            $this->loadAll($service);
            $this->flashMessage = ucfirst(str_replace('_', ' ', $providerKey)).' integration updated.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    protected function loadAll(SystemSettingsService $service): void
    {
        $business = app(BusinessContactService::class)->get();
        $this->businessName = $business['business_name'];
        $this->phoneCountryCode = $business['phone_country_code'];
        $this->phoneNumber = $business['phone_number'];
        $this->businessEmail = $business['email'];
        $this->addressLine = $business['address_line'];
        $this->areaLocality = $business['area_locality'];
        $this->city = $business['city'];
        $this->district = $business['district'];
        $this->state = $business['state'];
        $this->country = $business['country'];
        $this->pinCode = $business['pin_code'];
        $this->websiteUrl = $business['website_url'];

        $general = $service->getGeneralSettings();
        $this->platformName = $general['platform_name'];
        $this->supportEmail = $general['support_email'];
        $this->supportPhone = $general['support_phone'];
        $this->businessAddress = $general['business_address'];
        $this->defaultCurrency = $general['default_currency'];
        $this->timezone = $general['timezone'];
        $this->dateFormat = $general['date_format'];
        $this->timeFormat = $general['time_format'];

        $booking = $service->getBookingSettings();
        $this->responseTimeoutMinutes = $booking['response_timeout_minutes'];
        $this->cancellationWindowMinutes = $booking['cancellation_window_minutes'];
        $this->allowCustomerCancellation = $booking['allow_customer_cancellation'];
        $this->maxAdvanceBookingDays = $booking['max_advance_booking_days'];
        $this->autoExpirePending = $booking['auto_expire_pending'];

        $otp = $service->getAuthOtpSettings();
        $this->passwordLoginEnabled = $otp['password_login_enabled'];
        $this->otpEnabled = $otp['otp_enabled'];
        $this->whatsappOtpEnabled = $otp['whatsapp_otp_enabled'];
        $this->firebaseOtpEnabled = $otp['firebase_otp_enabled'];
        $this->msg91OtpEnabled = $otp['msg91_otp_enabled'];
        $this->defaultOtpProvider = (string) ($otp['default_otp_provider'] ?? '');
        $this->activeOtpProvider = $otp['active_provider'];
        $this->developmentMode = $otp['development_mode'];
        $this->otpLength = $otp['otp_length'];
        $this->expirySeconds = $otp['expiry_seconds'];
        $this->resendCooldownSeconds = $otp['resend_cooldown_seconds'];
        $this->maxAttempts = $otp['max_attempts'];
        $this->rateLimitPerHour = $otp['rate_limit_per_hour'];

        $this->authProvidersOverview = $service->getAuthProvidersOverview();
        foreach ($this->authProvidersOverview as $key => $item) {
            $public = $item['public_config'] ?? [];
            if (! isset($this->authProviderForms[$key])) {
                $this->authProviderForms[$key] = [];
            }
            foreach (SystemSettingsService::AUTH_PROVIDERS[$key]['public_fields'] as $pubField) {
                $default = match ($pubField) {
                    'environment' => 'sandbox',
                    'timeout_seconds' => '10',
                    'template_language' => 'en_US',
                    default => '',
                };
                $this->authProviderForms[$key][$pubField] = (string) ($public[$pubField] ?? $default);
            }
            foreach (SystemSettingsService::AUTH_PROVIDERS[$key]['secret_fields'] as $secField) {
                $this->authProviderForms[$key][$secField] ??= '';
            }
        }

        $this->integrationsOverview = $service->getIntegrationsOverview();
        foreach ($this->integrationsOverview['integrations'] as $key => $item) {
            if (! isset($this->integrationForms[$key])) {
                $this->integrationForms[$key] = [];
                foreach ($item['fields'] as $field) {
                    $this->integrationForms[$key][$field] = '';
                }
            }
            $this->integrationForms[$key]['is_enabled'] = $item['is_enabled'];
            $this->integrationForms[$key]['environment'] = $item['environment'];
        }

        $this->socialForms = app(WebsiteCmsService::class)->getSocialMediaSettings();
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(): View
    {
        $previewSocialLinks = collect($this->socialForms)
            ->filter(fn ($row) => ! empty($row['enabled']) && trim((string) ($row['url'] ?? '')) !== '' && filter_var(trim((string) $row['url']), FILTER_VALIDATE_URL) !== false)
            ->map(fn ($row) => [
                'platform' => $row['platform'],
                'name' => $row['name'],
                'url' => trim((string) $row['url']),
                'order' => WebsiteCmsService::SOCIAL_PLATFORMS[$row['platform']]['order'] ?? 99,
            ])
            ->values()
            ->all();

        return view('livewire.admin.settings.index', [
            'previewSocialLinks' => $previewSocialLinks,
        ]);
    }
}
