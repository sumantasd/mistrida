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
        'support_email' => 'support@mistrida.in',
        'support_phone' => '+91 90000 00000',
        'business_address' => 'Kolkata, West Bengal, India',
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
        'active_provider' => 'development',
        'development_mode' => true,
        'otp_mandatory' => false,
        'otp_length' => 6,
        'expiry_seconds' => 300,
        'resend_cooldown_seconds' => 60,
        'max_attempts' => 5,
        'rate_limit_per_hour' => 5,
    ];

    /** @var array<string, array{category: string, label: string, required_fields: list<string>, fields: list<string>}> */
    public const INTEGRATIONS = [
        'whatsapp' => [
            'category' => 'auth',
            'label' => 'WhatsApp OTP Provider',
            'required_fields' => ['api_key', 'sender_id'],
            'fields' => ['api_key', 'sender_id', 'webhook_secret'],
        ],
        'sms' => [
            'category' => 'auth',
            'label' => 'SMS OTP Provider',
            'required_fields' => ['api_key', 'sender_id'],
            'fields' => ['api_key', 'sender_id', 'template_id'],
        ],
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

        return [
            'platform_name' => (string) ($rows['platform_name'] ?? self::GENERAL_DEFAULTS['platform_name']),
            'support_email' => (string) ($rows['support_email'] ?? self::GENERAL_DEFAULTS['support_email']),
            'support_phone' => (string) ($rows['support_phone'] ?? self::GENERAL_DEFAULTS['support_phone']),
            'business_address' => (string) ($rows['business_address'] ?? self::GENERAL_DEFAULTS['business_address']),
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

        return [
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
            'active_provider' => $provider,
            'development_mode' => $devMode ? '1' : '0',
            'otp_mandatory' => ! empty($data['otp_mandatory']) ? '1' : '0',
            'otp_length' => (string) (int) $data['otp_length'],
            'expiry_seconds' => (string) (int) $data['expiry_seconds'],
            'resend_cooldown_seconds' => (string) (int) $data['resend_cooldown_seconds'],
            'max_attempts' => (string) (int) $data['max_attempts'],
            'rate_limit_per_hour' => (string) (int) $data['rate_limit_per_hour'],
        ];

        $this->persistGroup('auth_otp', $pairs, []);

        $this->activityLogger->log(
            action: 'settings.auth_otp_updated',
            summary: "Updated authentication & OTP settings (provider: {$provider})",
            actor: $actor,
            newValues: ['setting_group' => 'auth_otp', 'setting_key' => 'active_provider', 'status' => $provider]
        );

        return $this->getAuthOtpSettings();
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
            $creds = is_array($setting?->encrypted_credentials) ? $setting->encrypted_credentials : [];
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
                'is_configured' => $missingRequired === [],
                'missing_fields' => $missingRequired,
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

            $creds = is_array($setting->encrypted_credentials) ? $setting->encrypted_credentials : [];
            foreach ($meta['fields'] as $field) {
                if (isset($data[$field]) && trim((string) $data[$field]) !== '') {
                    $creds[$field] = trim((string) $data[$field]);
                }
            }

            $enable = ! empty($data['is_enabled']);
            if ($enable) {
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

            $setting->fill([
                'is_enabled' => $enable,
                'public_config' => ['environment' => $environment],
                'encrypted_credentials' => $creds,
                'updated_by' => $actor->id,
            ]);
            $setting->save();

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
