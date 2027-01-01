<?php

namespace App\Services\Admin;

use App\Models\IntegrationSetting;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Finance\GatewayConfigService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SystemSettingsService
{
    public const GENERAL_DEFAULTS = [
        'platform_name' => 'Mistri Da',
        'company_name' => 'Mistrida Technologies',
        'support_email' => 'support@mistrida.com',
        'support_phone' => '+91 7029737769',
        'business_address' => '2 No. Rathdanga Muchipara Lane, Rathtala Busstand, Ranaghat, Nadia, West Bengal, India – PIN 741201',
        'default_currency' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'date_format' => 'd M Y',
        'time_format' => 'h:i A',
    ];

    public const BOOKING_DEFAULTS = [
        'response_timeout_minutes' => 60,
        'cancellation_window_minutes' => 30,
        'allow_customer_cancellation' => true,
        'max_advance_booking_days' => 30,
        'auto_expire_pending' => true,
    ];

    public const AUTH_OTP_DEFAULTS = [
        'password_login_enabled' => true,
        'otp_enabled' => false,
        'whatsapp_otp_enabled' => false,
        'firebase_otp_enabled' => false,
        'msg91_otp_enabled' => false,
        'default_otp_provider' => null,
        'active_provider' => 'development',
        'development_mode' => true,
        'otp_mandatory' => false,
        'otp_length' => 6,
        'expiry_seconds' => 300,
        'resend_cooldown_seconds' => 60,
        'max_attempts' => 5,
        'rate_limit_per_hour' => 5,
    ];

    public const AUTH_PROVIDERS = [
        'whatsapp_otp' => [
            'label' => 'WhatsApp Business Cloud API',
            'public_fields' => ['environment', 'phone_number_id', 'business_account_id', 'template_name', 'template_language', 'timeout_seconds'],
            'secret_fields' => ['access_token'],
            'required_public' => ['phone_number_id', 'template_name'],
            'required_secret' => ['access_token'],
            'toggle_key' => 'whatsapp_otp_enabled',
        ],
        'msg91_otp' => [
            'label' => 'MSG91 SMS Gateway',
            'public_fields' => ['environment', 'template_id', 'sender_id', 'timeout_seconds'],
            'secret_fields' => ['auth_key'],
            'required_public' => ['template_id'],
            'required_secret' => ['auth_key'],
            'toggle_key' => 'msg91_otp_enabled',
        ],
        'firebase_otp' => [
            'label' => 'Firebase Phone Authentication',
            'public_fields' => ['environment', 'project_id', 'timeout_seconds'],
            'secret_fields' => ['web_api_key', 'service_account_json'],
            'required_public' => ['project_id'],
            'required_secret' => [],
            'toggle_key' => 'firebase_otp_enabled',
        ],
    ];

    /** @var array<string, array{category: string, label: string, required_fields: list<string>, fields: list<string>}> */
    public const INTEGRATIONS = [
        'email' => [
            'category' => 'notification',
            'label' => 'Transactional Email Provider',
            'required_fields' => ['host', 'username', 'password'],
            'fields' => ['host', 'port', 'username', 'password', 'from_address'],
        ],
        'firebase' => [
            'category' => 'notification',
            'label' => 'Firebase (FCM / Push)',
            'required_fields' => ['project_id', 'server_key'],
            'fields' => ['project_id', 'server_key', 'sender_id'],
        ],
        'google_maps' => [
            'category' => 'maps',
            'label' => 'Google Maps Platform',
            'required_fields' => ['api_key'],
            'fields' => ['api_key', 'region'],
        ],
    ];

    public function __construct(
        protected ActivityLogger $activityLogger,
        protected GatewayConfigService $gatewayConfigService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getGeneralSettings(): array
    {
        $rows = $this->groupMap('general');
        $business = app(\App\Services\BusinessContactService::class)->get();

        return [
            'platform_name' => (string) ($rows['platform_name'] ?? self::GENERAL_DEFAULTS['platform_name']),
            'support_email' => $business['email'],
            'support_phone' => $business['phone_international'],
            'business_address' => $business['full_address'],
            'default_currency' => (string) ($rows['default_currency'] ?? self::GENERAL_DEFAULTS['default_currency']),
            'timezone' => (string) ($rows['timezone'] ?? self::GENERAL_DEFAULTS['timezone']),
            'date_format' => (string) ($rows['date_format'] ?? self::GENERAL_DEFAULTS['date_format']),
            'time_format' => (string) ($rows['time_format'] ?? self::GENERAL_DEFAULTS['time_format']),
            'logo_url' => asset('images/mistri-da-logo.png'),
            'favicon_url' => asset('favicon-32x32.png'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateGeneralSettings(array $data, User $actor): array
    {
        $pairs = [
            'platform_name' => trim((string) $data['platform_name']),
            'support_email' => trim((string) $data['support_email']),
            'support_phone' => trim((string) $data['support_phone']),
            'business_address' => trim((string) $data['business_address']),
            'default_currency' => strtoupper(trim((string) $data['default_currency'])),
            'timezone' => trim((string) $data['timezone']),
            'date_format' => trim((string) $data['date_format']),
            'time_format' => trim((string) $data['time_format']),
        ];

        $this->persistGroup('general', $pairs, ['platform_name', 'support_email', 'support_phone', 'default_currency', 'timezone']);

        $this->activityLogger->log(
            action: 'settings.general_updated',
            summary: 'Updated general platform settings',
            actor: $actor,
            newValues: ['setting_group' => 'general', 'setting_key' => 'platform_general']
        );

        return $this->getGeneralSettings();
    }

    /**
     * @return array<string, mixed>
     */
    public function getBookingSettings(): array
    {
        $rows = $this->groupMap('booking');

        return [
            'response_timeout_minutes' => isset($rows['response_timeout_minutes'])
                ? (int) $rows['response_timeout_minutes']
                : (int) config('booking.response_timeout_minutes', self::BOOKING_DEFAULTS['response_timeout_minutes']),
            'cancellation_window_minutes' => isset($rows['cancellation_window_minutes'])
                ? (int) $rows['cancellation_window_minutes']
                : self::BOOKING_DEFAULTS['cancellation_window_minutes'],
            'allow_customer_cancellation' => isset($rows['allow_customer_cancellation'])
                ? filter_var($rows['allow_customer_cancellation'], FILTER_VALIDATE_BOOLEAN)
                : self::BOOKING_DEFAULTS['allow_customer_cancellation'],
            'max_advance_booking_days' => isset($rows['max_advance_booking_days'])
                ? (int) $rows['max_advance_booking_days']
                : self::BOOKING_DEFAULTS['max_advance_booking_days'],
            'auto_expire_pending' => isset($rows['auto_expire_pending'])
                ? filter_var($rows['auto_expire_pending'], FILTER_VALIDATE_BOOLEAN)
                : self::BOOKING_DEFAULTS['auto_expire_pending'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateBookingSettings(array $data, User $actor): array
    {
        $pairs = [
            'response_timeout_minutes' => (string) (int) $data['response_timeout_minutes'],
            'cancellation_window_minutes' => (string) (int) $data['cancellation_window_minutes'],
            'allow_customer_cancellation' => ! empty($data['allow_customer_cancellation']) ? '1' : '0',
            'max_advance_booking_days' => (string) (int) $data['max_advance_booking_days'],
            'auto_expire_pending' => ! empty($data['auto_expire_pending']) ? '1' : '0',
        ];

        $this->persistGroup('booking', $pairs, ['response_timeout_minutes', 'max_advance_booking_days']);

        $this->activityLogger->log(
            action: 'settings.booking_updated',
            summary: 'Updated booking configuration settings',
            actor: $actor,
            newValues: ['setting_group' => 'booking', 'setting_key' => 'response_timeout_minutes']
        );

        return $this->getBookingSettings();
    }

    /**
     * @return array<string, mixed>
     */
    public function getAuthOtpSettings(): array
    {
        $rows = $this->groupMap('auth_otp');

        $passwordLoginEnabled = isset($rows['password_login_enabled'])
            ? filter_var($rows['password_login_enabled'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $otpEnabled = isset($rows['otp_enabled'])
            ? filter_var($rows['otp_enabled'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $whatsappEnabled = isset($rows['whatsapp_otp_enabled'])
            ? filter_var($rows['whatsapp_otp_enabled'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $firebaseEnabled = isset($rows['firebase_otp_enabled'])
            ? filter_var($rows['firebase_otp_enabled'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $msg91Enabled = isset($rows['msg91_otp_enabled'])
            ? filter_var($rows['msg91_otp_enabled'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $defaultProvider = isset($rows['default_otp_provider']) && in_array($rows['default_otp_provider'], ['whatsapp', 'firebase', 'msg91'], true)
            ? (string) $rows['default_otp_provider']
            : null;

        return [
            'password_login_enabled' => $passwordLoginEnabled,
            'otp_enabled' => $otpEnabled,
            'whatsapp_otp_enabled' => $whatsappEnabled,
            'firebase_otp_enabled' => $firebaseEnabled,
            'msg91_otp_enabled' => $msg91Enabled,
            'default_otp_provider' => $defaultProvider,
            'active_provider' => (string) ($rows['active_provider'] ?? config('otp.driver', self::AUTH_OTP_DEFAULTS['active_provider'])),
            'development_mode' => isset($rows['development_mode'])
                ? filter_var($rows['development_mode'], FILTER_VALIDATE_BOOLEAN)
                : ((string) config('otp.driver', 'development') === 'development'),
            'otp_mandatory' => isset($rows['otp_mandatory'])
                ? filter_var($rows['otp_mandatory'], FILTER_VALIDATE_BOOLEAN)
                : (bool) config('otp.mandatory', false),
            'otp_length' => isset($rows['otp_length']) ? (int) $rows['otp_length'] : (int) config('otp.length', self::AUTH_OTP_DEFAULTS['otp_length']),
            'expiry_seconds' => isset($rows['expiry_seconds']) ? (int) $rows['expiry_seconds'] : (int) config('otp.expiry_seconds', self::AUTH_OTP_DEFAULTS['expiry_seconds']),
            'resend_cooldown_seconds' => isset($rows['resend_cooldown_seconds']) ? (int) $rows['resend_cooldown_seconds'] : (int) config('otp.resend_cooldown_seconds', self::AUTH_OTP_DEFAULTS['resend_cooldown_seconds']),
            'max_attempts' => isset($rows['max_attempts']) ? (int) $rows['max_attempts'] : (int) config('otp.max_attempts', self::AUTH_OTP_DEFAULTS['max_attempts']),
            'rate_limit_per_hour' => isset($rows['rate_limit_per_hour']) ? (int) $rows['rate_limit_per_hour'] : self::AUTH_OTP_DEFAULTS['rate_limit_per_hour'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateAuthOtpSettings(array $data, User $actor): array
    {
        $passwordLoginEnabled = array_key_exists('password_login_enabled', $data)
            ? ! empty($data['password_login_enabled'])
            : true;
        $otpEnabled = ! empty($data['otp_enabled']);
        $whatsappEnabled = ! empty($data['whatsapp_otp_enabled']);
        $firebaseEnabled = ! empty($data['firebase_otp_enabled']);
        $msg91Enabled = ! empty($data['msg91_otp_enabled']);
        $defaultOtpProvider = isset($data['default_otp_provider']) && in_array($data['default_otp_provider'], ['whatsapp', 'firebase', 'msg91'], true)
            ? (string) $data['default_otp_provider']
            : null;

        if (! $passwordLoginEnabled && ! $otpEnabled) {
            throw ValidationException::withMessages([
                'password_login_enabled' => 'At least one authentication method (Password Login or OTP) must remain enabled.',
            ]);
        }

        if (! $passwordLoginEnabled && $otpEnabled) {
            $overview = $this->getAuthProvidersOverview();
            $hasUsableOtpProvider = ($whatsappEnabled && ($overview['whatsapp_otp']['is_configured'] ?? false))
                || ($firebaseEnabled && ($overview['firebase_otp']['is_configured'] ?? false))
                || ($msg91Enabled && ($overview['msg91_otp']['is_configured'] ?? false));

            if (! $hasUsableOtpProvider) {
                throw ValidationException::withMessages([
                    'password_login_enabled' => 'Cannot disable Password Login unless at least one OTP provider (WhatsApp, Firebase, or MSG91) is enabled and configured in Integrations.',
                ]);
            }
        }

        $provider = (string) ($data['active_provider'] ?? 'development');
        $devMode = ! empty($data['development_mode']);

        if ($provider !== 'development') {
            $integration = IntegrationSetting::query()
                ->where('category', 'auth')
                ->where('provider_key', $provider)
                ->first();

            if (! $integration || ! $integration->is_enabled) {
                throw ValidationException::withMessages([
                    'active_provider' => "Cannot activate '{$provider}' OTP provider until its credentials are configured and enabled under Integrations.",
                ]);
            }
        }

        $pairs = [
            'password_login_enabled' => $passwordLoginEnabled ? '1' : '0',
            'otp_enabled' => $otpEnabled ? '1' : '0',
            'whatsapp_otp_enabled' => $whatsappEnabled ? '1' : '0',
            'firebase_otp_enabled' => $firebaseEnabled ? '1' : '0',
            'msg91_otp_enabled' => $msg91Enabled ? '1' : '0',
            'default_otp_provider' => $defaultOtpProvider ?? '',
            'active_provider' => $provider,
            'development_mode' => $devMode ? '1' : '0',
            'otp_mandatory' => ! empty($data['otp_mandatory']) ? '1' : '0',
            'otp_length' => (string) (int) ($data['otp_length'] ?? 6),
            'expiry_seconds' => (string) (int) ($data['expiry_seconds'] ?? 300),
            'resend_cooldown_seconds' => (string) (int) ($data['resend_cooldown_seconds'] ?? 60),
            'max_attempts' => (string) (int) ($data['max_attempts'] ?? 5),
            'rate_limit_per_hour' => (string) (int) ($data['rate_limit_per_hour'] ?? 5),
        ];

        $this->persistGroup('auth_otp', $pairs, []);

        $this->activityLogger->log(
            action: 'settings.auth_otp_updated',
            summary: "Updated authentication & OTP settings (password: ".($passwordLoginEnabled ? 'ON' : 'OFF').", otp: ".($otpEnabled ? 'ON' : 'OFF').')',
            actor: $actor,
            newValues: ['setting_group' => 'auth_otp', 'setting_key' => 'otp_enabled', 'status' => $otpEnabled ? 'enabled' : 'disabled']
        );

        return $this->getAuthOtpSettings();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getAuthProvidersOverview(): array
    {
        $rows = IntegrationSetting::query()
            ->where('category', 'auth')
            ->whereIn('provider_key', array_keys(self::AUTH_PROVIDERS))
            ->get()
            ->keyBy('provider_key');

        $authSettings = $this->getAuthOtpSettings();
        $otpMasterOn = (bool) ($authSettings['otp_enabled'] ?? false);

        $out = [];
        foreach (self::AUTH_PROVIDERS as $key => $meta) {
            $setting = $rows->get($key);
            $public = is_array($setting?->public_config) ? $setting->public_config : [];
            $credState = $setting ? $setting->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
            $creds = $credState['credentials'];
            $unreadable = $credState['unreadable'];

            $masked = [];
            foreach ($meta['secret_fields'] as $field) {
                $masked[$field] = $this->maskSecret((string) ($creds[$field] ?? ''));
            }

            $missing = [];
            foreach ($meta['required_public'] as $req) {
                if (trim((string) ($public[$req] ?? '')) === '') {
                    $missing[] = $req;
                }
            }
            foreach ($meta['required_secret'] as $req) {
                if (trim((string) ($creds[$req] ?? '')) === '') {
                    $missing[] = $req;
                }
            }

            $providerToggleOn = (bool) ($authSettings[$meta['toggle_key']] ?? false);

            $out[$key] = [
                'provider_key' => $key,
                'label' => $meta['label'],
                'is_enabled' => $otpMasterOn && $providerToggleOn,
                'provider_toggle_on' => $providerToggleOn,
                'is_configured' => ! $unreadable && $missing === [],
                'credentials_unreadable' => $unreadable,
                'missing_fields' => $unreadable ? ['reconfiguration_required'] : $missing,
                'environment' => (string) ($public['environment'] ?? 'sandbox'),
                'test_status' => (string) ($public['test_status'] ?? 'testing_required'),
                'public_config' => $public,
                'masked_fields' => $masked,
                'updated_at' => $setting?->updated_at?->toIso8601String(),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveAuthProviderConfig(string $providerKey, array $data, User $actor): array
    {
        if (! array_key_exists($providerKey, self::AUTH_PROVIDERS)) {
            throw ValidationException::withMessages([
                'provider_key' => "Unsupported auth provider: {$providerKey}.",
            ]);
        }

        $meta = self::AUTH_PROVIDERS[$providerKey];

        return DB::transaction(function () use ($providerKey, $meta, $data, $actor): array {
            $setting = IntegrationSetting::query()
                ->where('category', 'auth')
                ->where('provider_key', $providerKey)
                ->lockForUpdate()
                ->first();

            if (! $setting) {
                $setting = new IntegrationSetting([
                    'category' => 'auth',
                    'provider_key' => $providerKey,
                    'is_enabled' => false,
                ]);
            }

            $public = is_array($setting->public_config) ? $setting->public_config : [];
            $credState = $setting->exists ? $setting->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
            $creds = $credState['credentials'];
            $anySecretUpdated = false;

            foreach ($meta['public_fields'] as $field) {
                if (array_key_exists($field, $data)) {
                    $public[$field] = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
                }
            }

            foreach ($meta['secret_fields'] as $field) {
                if (isset($data[$field])) {
                    $trimmed = trim((string) $data[$field]);
                    if ($trimmed === '') {
                        continue;
                    }
                    if (preg_match('/^\*{4,}/', $trimmed) === 1) {
                        throw ValidationException::withMessages([
                            $field => 'Masked placeholder values cannot be saved as credentials.',
                        ]);
                    }
                    $creds[$field] = $trimmed;
                    $anySecretUpdated = true;
                }
            }

            foreach ($meta['required_public'] as $req) {
                if (trim((string) ($public[$req] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        $req => ucfirst(str_replace('_', ' ', $req)).' is required.',
                    ]);
                }
            }
            foreach ($meta['required_secret'] as $req) {
                if (trim((string) ($creds[$req] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        $req => ucfirst(str_replace('_', ' ', $req)).' is required.',
                    ]);
                }
            }

            $attributes = [
                'public_config' => $public,
                'updated_by' => $actor->id,
            ];
            if (! $credState['unreadable']) {
                $attributes['encrypted_credentials'] = $creds;
            }

            $setting->fill($attributes);
            $setting->save();

            if ($credState['unreadable'] && $anySecretUpdated) {
                $setting->replaceUnreadableCredentials($creds);
                $setting = $setting->fresh();
            }

            $this->activityLogger->log(
                action: 'auth_provider.updated',
                summary: "Updated {$meta['label']} configuration",
                actor: $actor,
                subject: $setting,
                newValues: ['provider_code' => $providerKey]
            );

            return $this->getAuthProvidersOverview()[$providerKey];
        });
    }

    /**
     * Return safe, masked summaries of non-payment integrations + read-only payment gateway summary.
     *
     * @return array<string, mixed>
     */
    public function getIntegrationsOverview(): array
    {
        $rows = IntegrationSetting::query()
            ->whereIn('provider_key', array_keys(self::INTEGRATIONS))
            ->get()
            ->keyBy('provider_key');

        $items = [];
        foreach (self::INTEGRATIONS as $key => $meta) {
            $setting = $rows->get($key);
            $credState = $setting ? $setting->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
            $creds = $credState['credentials'];
            $unreadable = $credState['unreadable'];
            $public = is_array($setting?->public_config) ? $setting->public_config : [];

            $masked = [];
            foreach ($creds as $field => $val) {
                $masked[$field] = $this->maskSecret((string) $val);
            }

            $missingRequired = [];
            foreach ($meta['required_fields'] as $req) {
                if (trim((string) ($creds[$req] ?? '')) === '') {
                    $missingRequired[] = $req;
                }
            }

            $items[$key] = [
                'provider_key' => $key,
                'category' => $meta['category'],
                'label' => $meta['label'],
                'fields' => $meta['fields'],
                'is_enabled' => (bool) ($setting?->is_enabled ?? false),
                'environment' => (string) ($public['environment'] ?? 'sandbox'),
                'is_configured' => ! $unreadable && $missingRequired === [],
                'credentials_unreadable' => $unreadable,
                'missing_fields' => $unreadable ? ['reconfiguration_required'] : $missingRequired,
                'masked_fields' => $masked,
                'updated_at' => $setting?->updated_at?->toIso8601String(),
            ];
        }

        return [
            'integrations' => $items,
            'payment_gateways' => $this->gatewayConfigService->listProvidersPublic(),
        ];
    }

    /**
     * Update a non-payment integration safely without overwriting existing secrets when omitted.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateIntegration(string $providerKey, array $data, User $actor): array
    {
        if (! array_key_exists($providerKey, self::INTEGRATIONS)) {
            throw ValidationException::withMessages([
                'provider_key' => "Unsupported integration provider: {$providerKey}.",
            ]);
        }

        $meta = self::INTEGRATIONS[$providerKey];

        return DB::transaction(function () use ($providerKey, $meta, $data, $actor): array {
            $setting = IntegrationSetting::query()
                ->where('category', $meta['category'])
                ->where('provider_key', $providerKey)
                ->lockForUpdate()
                ->first();

            if (! $setting) {
                $setting = new IntegrationSetting([
                    'category' => $meta['category'],
                    'provider_key' => $providerKey,
                    'is_enabled' => false,
                ]);
            }

            $credState = $setting->exists ? $setting->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
            $creds = $credState['credentials'];
            $anyFieldUpdated = false;
            foreach ($meta['fields'] as $field) {
                if (isset($data[$field]) && trim((string) $data[$field]) !== '') {
                    $creds[$field] = trim((string) $data[$field]);
                    $anyFieldUpdated = true;
                }
            }

            $enable = ! empty($data['is_enabled']);
            if ($enable) {
                if ($credState['unreadable'] && ! $anyFieldUpdated) {
                    throw ValidationException::withMessages([
                        'is_enabled' => "{$meta['label']} stored credentials could not be decrypted and must be reconfigured before enabling.",
                    ]);
                }
                foreach ($meta['required_fields'] as $req) {
                    if (trim((string) ($creds[$req] ?? '')) === '') {
                        throw ValidationException::withMessages([
                            'is_enabled' => "{$meta['label']} cannot be enabled until required credentials ({$req}) are configured.",
                        ]);
                    }
                }
            }

            $environment = in_array(($data['environment'] ?? 'sandbox'), ['sandbox', 'production'], true)
                ? (string) $data['environment']
                : 'sandbox';

            $attributes = [
                'is_enabled' => $enable,
                'public_config' => ['environment' => $environment],
                'updated_by' => $actor->id,
            ];
            if (! $credState['unreadable']) {
                $attributes['encrypted_credentials'] = $creds;
            }

            $setting->fill($attributes);
            $setting->save();

            if ($credState['unreadable'] && $anyFieldUpdated) {
                $setting->replaceUnreadableCredentials($creds);
                $setting = $setting->fresh();
            }

            $this->activityLogger->log(
                action: 'settings.integration_updated',
                summary: "Updated {$meta['label']} integration ({$environment})",
                actor: $actor,
                subject: $setting,
                newValues: ['provider_code' => $providerKey, 'is_enabled' => $enable]
            );

            return $this->getIntegrationsOverview()['integrations'][$providerKey];
        });
    }

    /**
     * @return array<string, ?string>
     */
    protected function groupMap(string $group): array
    {
        return SystemSetting::query()
            ->where('group', $group)
            ->pluck('value', 'key')
            ->all();
    }

    /**
     * @param  array<string, string>  $pairs
     * @param  list<string>  $publicKeys
     */
    protected function persistGroup(string $group, array $pairs, array $publicKeys): void
    {
        DB::transaction(function () use ($group, $pairs, $publicKeys): void {
            foreach ($pairs as $key => $value) {
                SystemSetting::query()->updateOrCreate(
                    ['group' => $group, 'key' => $key],
                    ['value' => $value, 'is_public' => in_array($key, $publicKeys, true)]
                );
            }
        });
    }

    protected function maskSecret(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }
        $len = mb_strlen($trimmed);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', max(4, $len - 4)).mb_substr($trimmed, -4);
    }
}
