<?php

namespace App\Livewire\Admin\Settings;

use App\Services\Admin\SystemSettingsService;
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

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(SystemSettingsService $service): void
    {
        abort_unless(auth()->user()?->can('auth.settings.manage'), 403);

        if (! in_array($this->activeTab, ['general', 'booking', 'auth_otp', 'integrations'], true)) {
            $this->activeTab = 'general';
        }

        $this->loadAll($service);
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['general', 'booking', 'auth_otp', 'integrations'], true) ? $tab : 'general';
        $this->resetMessages();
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
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(): View
    {
        return view('livewire.admin.settings.index');
    }
}
