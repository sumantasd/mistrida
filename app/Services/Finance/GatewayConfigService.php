<?php

namespace App\Services\Finance;

use App\Contracts\PaymentGatewayInterface;
use App\Models\IntegrationSetting;
use App\Models\IntegrationSettingHistory;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use App\Services\Finance\Gateways\CashfreeGateway;
use App\Services\Finance\Gateways\PhonePeGateway;
use App\Services\Finance\Gateways\RazorpayGateway;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class GatewayConfigService
{
    public const PROVIDERS = ['phonepe', 'cashfree', 'razorpay'];
    public const PUBLIC_CACHE_KEY = 'finance:public_payment_config';

    public function __construct(
        protected ActivityLogger $activityLogger,
        protected PhonePeGateway $phonePeGateway,
        protected CashfreeGateway $cashfreeGateway,
        protected RazorpayGateway $razorpayGateway,
    ) {}

    public function adapter(string $providerKey): PaymentGatewayInterface
    {
        return match ($providerKey) {
            'phonepe' => $this->phonePeGateway,
            'cashfree' => $this->cashfreeGateway,
            'razorpay' => $this->razorpayGateway,
            default => throw ValidationException::withMessages([
                'provider_key' => "Unsupported payment gateway provider: {$providerKey}.",
            ]),
        };
    }

    /**
     * Return safe, masked provider summaries for Admin UI & API.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listProvidersPublic(): array
    {
        $settings = IntegrationSetting::query()
            ->where('category', 'payment')
            ->whereIn('provider_key', self::PROVIDERS)
            ->get()
            ->keyBy('provider_key');

        $result = [];
        foreach (self::PROVIDERS as $key) {
            $setting = $settings->get($key);
            $result[] = $this->formatPublicProvider($key, $setting);
        }

        return $result;
    }

    /**
     * Return safe public payment configuration for Website & Flutter apps.
     *
     * @return array<string, mixed>
     */
    public function getPublicPaymentConfig(): array
    {
        return Cache::remember(self::PUBLIC_CACHE_KEY, now()->addMinutes(5), function (): array {
            $active = IntegrationSetting::query()
                ->where('category', 'payment')
                ->where('is_enabled', true)
                ->first();

            $financeRows = SystemSetting::query()
                ->where('group', 'finance')
                ->pluck('value', 'key')
                ->all();

            $cashEnabled = isset($financeRows['cash_on_service_enabled'])
                ? filter_var($financeRows['cash_on_service_enabled'], FILTER_VALIDATE_BOOLEAN)
                : true;

            $customerBookingOnlineEnabled = isset($financeRows['customer_booking_online_payment_enabled'])
                ? filter_var($financeRows['customer_booking_online_payment_enabled'], FILTER_VALIDATE_BOOLEAN)
                : false;

            $subscriptionOnlineEnabled = isset($financeRows['subscription_online_payment_enabled'])
                ? filter_var($financeRows['subscription_online_payment_enabled'], FILTER_VALIDATE_BOOLEAN)
                : false;

            $onlineEnabled = $active !== null && $customerBookingOnlineEnabled;
            $methods = [];
            if ($cashEnabled) {
                $methods[] = 'cash_on_service';
            }
            if ($onlineEnabled) {
                $methods[] = 'online_gateway';
            }

            return [
                'currency' => (string) ($financeRows['currency'] ?? 'INR'),
                'cash_on_service_enabled' => $cashEnabled,
                'online_payment_enabled' => $onlineEnabled,
                'customer_booking_online_payment_enabled' => $customerBookingOnlineEnabled,
                'subscription_online_payment_enabled' => $subscriptionOnlineEnabled,
                'wallet_recharge_online_payment_enabled' => $active !== null,
                'active_online_gateway' => $active?->provider_key,
                'active_environment' => $active ? ($active->public_config['environment'] ?? 'sandbox') : null,
                'available_methods' => $methods,
            ];
        });
    }

    public function isCustomerBookingOnlineEnabled(): bool
    {
        $val = SystemSetting::query()
            ->where('group', 'finance')
            ->where('key', 'customer_booking_online_payment_enabled')
            ->value('value');

        return $val !== null && filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public function isSubscriptionOnlineEnabled(): bool
    {
        $val = SystemSetting::query()
            ->where('group', 'finance')
            ->where('key', 'subscription_online_payment_enabled')
            ->value('value');

        return $val !== null && filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public function setPaymentFeatureFlag(string $key, bool $enabled, User $actor): void
    {
        if (! in_array($key, ['customer_booking_online_payment_enabled', 'subscription_online_payment_enabled'], true)) {
            throw ValidationException::withMessages(['key' => 'Invalid payment feature flag.']);
        }

        SystemSetting::query()->updateOrCreate(
            ['group' => 'finance', 'key' => $key],
            ['value' => $enabled ? '1' : '0', 'updated_by' => $actor->id]
        );

        Cache::forget(self::PUBLIC_CACHE_KEY);

        $this->activityLogger->log(
            action: 'payment.feature_flag_updated',
            summary: "{$key} set to ".($enabled ? 'enabled' : 'disabled'),
            actor: $actor,
            newValues: ['key' => $key, 'enabled' => $enabled]
        );
    }

    /**
     * Update provider credentials and public configuration safely.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateProviderConfig(string $providerKey, array $data, User $actor): array
    {
        $adapter = $this->adapter($providerKey);
        $environment = in_array(($data['environment'] ?? 'sandbox'), ['sandbox', 'production'], true)
            ? (string) $data['environment']
            : 'sandbox';

        return DB::transaction(function () use ($providerKey, $adapter, $environment, $data, $actor): array {
            $setting = IntegrationSetting::query()
                ->where('category', 'payment')
                ->where('provider_key', $providerKey)
                ->lockForUpdate()
                ->first();

            if (! $setting) {
                $setting = new IntegrationSetting([
                    'category' => 'payment',
                    'provider_key' => $providerKey,
                    'is_enabled' => false,
                    'is_default' => $providerKey === 'phonepe',
                ]);
            }

            $public = is_array($setting->public_config) ? $setting->public_config : [];
            $credState = $this->readCredentialsSafely($setting, $providerKey);
            $creds = $credState['credentials'];
            $anyCredentialUpdated = false;

            foreach ([
                'merchant_id', 'client_id', 'client_secret', 'client_version',
                'app_id', 'key_id', 'key_secret', 'webhook_secret',
                'webhook_username', 'webhook_password', 'api_version',
            ] as $field) {
                if (isset($data[$field])) {
                    $trimmed = trim((string) $data[$field]);
                    if ($trimmed === '') {
                        continue;
                    }
                    if ($this->isMaskedPlaceholder($trimmed)) {
                        throw ValidationException::withMessages([
                            $field => 'Masked placeholder values cannot be saved as credentials. Please enter the actual value.',
                        ]);
                    }
                    $creds[$field] = $trimmed;
                    $anyCredentialUpdated = true;
                }
            }

            if (array_key_exists('callback_url', $data)) {
                $public['callback_url'] = trim((string) $data['callback_url']) ?: null;
            }

            $oldEnv = (string) ($public['environment'] ?? 'sandbox');
            $nextVersion = ((int) ($public['version'] ?? 0)) + 1;
            $public['environment'] = $environment;
            $public['version'] = $nextVersion;

            if ($oldEnv !== $environment) {
                // Reset last test status when switching environments so production requires a fresh test.
                $public['last_test_status'] = null;
                $public['last_test_message'] = null;
                $public['last_test_environment'] = null;
                $public['last_tested_at'] = null;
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

            if ($credState['unreadable'] && $anyCredentialUpdated) {
                DB::table('integration_settings')
                    ->where('id', $setting->id)
                    ->update([
                        'encrypted_credentials' => Crypt::encryptString(json_encode($creds, JSON_THROW_ON_ERROR)),
                    ]);
                $setting = $setting->fresh();
            }

            $this->recordHistory($setting, 'updated', $actor);
            $this->forgetCache();

            $this->activityLogger->log(
                action: 'gateway.configuration_updated',
                summary: "Updated {$adapter->label()} gateway configuration ({$environment}, v{$nextVersion})",
                actor: $actor,
                subject: $setting,
                oldValues: ['provider_code' => $providerKey],
                newValues: ['provider_code' => $providerKey, 'status' => $environment]
            );

            return $this->formatPublicProvider($providerKey, $setting->fresh());
        });
    }

    /**
     * Test provider credentials without initiating a real payment.
     *
     * @return array<string, mixed>
     */
    public function testProviderConnection(string $providerKey, User $actor): array
    {
        $adapter = $this->adapter($providerKey);

        return DB::transaction(function () use ($providerKey, $adapter, $actor): array {
            $setting = IntegrationSetting::query()
                ->where('category', 'payment')
                ->where('provider_key', $providerKey)
                ->lockForUpdate()
                ->firstOrFail();

            $public = is_array($setting->public_config) ? $setting->public_config : [];
            $environment = (string) ($public['environment'] ?? 'sandbox');
            $credState = $this->readCredentialsSafely($setting, $providerKey);
            if ($credState['unreadable']) {
                throw ValidationException::withMessages([
                    'provider_key' => "{$adapter->label()} stored credentials could not be decrypted and must be reconfigured before testing.",
                ]);
            }
            $creds = $credState['credentials'];

            $result = $adapter->testConnection($creds, $environment);

            $public['last_test_status'] = $result['status'];
            $public['last_test_message'] = $result['message'];
            $public['last_test_environment'] = $environment;
            $public['last_tested_at'] = now()->toIso8601String();

            $setting->update([
                'public_config' => $public,
                'updated_by' => $actor->id,
            ]);

            $this->recordHistory($setting, 'tested', $actor);
            $this->forgetCache();

            $this->activityLogger->log(
                action: 'gateway.connection_tested',
                summary: "Tested {$adapter->label()} ({$environment}) connection: {$result['status']}",
                actor: $actor,
                subject: $setting,
                newValues: ['provider_code' => $providerKey, 'status' => $result['status']]
            );

            return [
                'result' => $result,
                'provider' => $this->formatPublicProvider($providerKey, $setting->fresh()),
            ];
        });
    }

    /**
     * Activate a single online payment gateway, deactivating all others atomically.
     *
     * @return array<string, mixed>
     */
    public function activateProvider(string $providerKey, User $actor): array
    {
        $adapter = $this->adapter($providerKey);

        return DB::transaction(function () use ($providerKey, $adapter, $actor): array {
            $all = IntegrationSetting::query()
                ->where('category', 'payment')
                ->whereIn('provider_key', self::PROVIDERS)
                ->lockForUpdate()
                ->get()
                ->keyBy('provider_key');

            $target = $all->get($providerKey);
            if (! $target) {
                throw ValidationException::withMessages([
                    'provider_key' => "{$adapter->label()} configuration has not been initialized.",
                ]);
            }

            $public = is_array($target->public_config) ? $target->public_config : [];
            $environment = (string) ($public['environment'] ?? 'sandbox');
            $credState = $this->readCredentialsSafely($target, $providerKey);
            if ($credState['unreadable']) {
                throw ValidationException::withMessages([
                    'provider_key' => "{$adapter->label()} stored credentials could not be decrypted and must be reconfigured before activation.",
                ]);
            }
            $creds = $credState['credentials'];

            $errors = $adapter->validateCredentials($creds, $environment);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if ($environment === 'production') {
                $testPassed = ($public['last_test_status'] ?? null) === 'passed'
                    && ($public['last_test_environment'] ?? null) === 'production';

                if (! $testPassed) {
                    throw ValidationException::withMessages([
                        'provider_key' => 'Production activation requires a passed Connection Test in production mode first.',
                    ]);
                }
            }

            foreach ($all as $key => $row) {
                if ($key !== $providerKey && ($row->is_enabled || $row->is_default)) {
                    $row->update([
                        'is_enabled' => false,
                        'is_default' => false,
                        'updated_by' => $actor->id,
                    ]);
                    $this->recordHistory($row, 'deactivated', $actor);
                }
            }

            $public['version'] = ((int) ($public['version'] ?? 0)) + 1;
            $target->update([
                'is_enabled' => true,
                'is_default' => true,
                'public_config' => $public,
                'updated_by' => $actor->id,
            ]);

            SystemSetting::query()->updateOrCreate(
                ['group' => 'finance', 'key' => 'online_gateway_enabled'],
                ['value' => '1', 'is_public' => true]
            );

            $this->recordHistory($target, 'activated', $actor);
            $this->forgetCache();

            $this->activityLogger->log(
                action: 'gateway.activated',
                summary: "Activated {$adapter->label()} ({$environment}) as the active online payment gateway",
                actor: $actor,
                subject: $target,
                newValues: ['provider_code' => $providerKey, 'is_enabled' => true]
            );

            return $this->formatPublicProvider($providerKey, $target->fresh());
        });
    }

    /**
     * Deactivate an online gateway without deleting its stored credentials.
     *
     * @return array<string, mixed>
     */
    public function deactivateProvider(string $providerKey, User $actor): array
    {
        $adapter = $this->adapter($providerKey);

        return DB::transaction(function () use ($providerKey, $adapter, $actor): array {
            $target = IntegrationSetting::query()
                ->where('category', 'payment')
                ->where('provider_key', $providerKey)
                ->lockForUpdate()
                ->firstOrFail();

            $target->update([
                'is_enabled' => false,
                'updated_by' => $actor->id,
            ]);

            $anyEnabled = IntegrationSetting::query()
                ->where('category', 'payment')
                ->where('is_enabled', true)
                ->exists();

            if (! $anyEnabled) {
                SystemSetting::query()->updateOrCreate(
                    ['group' => 'finance', 'key' => 'online_gateway_enabled'],
                    ['value' => '0', 'is_public' => true]
                );
            }

            $this->recordHistory($target, 'deactivated', $actor);
            $this->forgetCache();

            $this->activityLogger->log(
                action: 'gateway.deactivated',
                summary: "Deactivated {$adapter->label()} payment gateway",
                actor: $actor,
                subject: $target,
                newValues: ['provider_code' => $providerKey, 'is_enabled' => false]
            );

            return $this->formatPublicProvider($providerKey, $target->fresh());
        });
    }

    /**
     * Restore a previous configuration snapshot for a provider.
     *
     * @return array<string, mixed>
     */
    public function rollbackToHistory(int $historyId, User $actor): array
    {
        return DB::transaction(function () use ($historyId, $actor): array {
            $history = IntegrationSettingHistory::query()->findOrFail($historyId);
            $adapter = $this->adapter($history->provider_key);

            $setting = IntegrationSetting::query()
                ->whereKey($history->integration_setting_id)
                ->lockForUpdate()
                ->firstOrFail();

            $public = is_array($history->public_config) ? $history->public_config : [];
            $currentVersion = (int) ($setting->public_config['version'] ?? 1);
            $public['version'] = $currentVersion + 1;
            $public['environment'] = $history->environment;

            $credState = $this->readCredentialsSafely($history, $history->provider_key);
            if ($credState['unreadable']) {
                throw ValidationException::withMessages([
                    'history_id' => "{$adapter->label()} snapshot credentials could not be decrypted with the current application key.",
                ]);
            }

            $currentState = $this->readCredentialsSafely($setting, $history->provider_key);
            if ($currentState['unreadable']) {
                $setting->update([
                    'public_config' => $public,
                    'updated_by' => $actor->id,
                ]);
                DB::table('integration_settings')
                    ->where('id', $setting->id)
                    ->update([
                        'encrypted_credentials' => Crypt::encryptString(json_encode($credState['credentials'], JSON_THROW_ON_ERROR)),
                    ]);
                $setting = $setting->fresh();
            } else {
                $setting->update([
                    'public_config' => $public,
                    'encrypted_credentials' => $credState['credentials'],
                    'updated_by' => $actor->id,
                ]);
            }

            $this->recordHistory($setting, 'rolled_back', $actor);
            $this->forgetCache();

            $this->activityLogger->log(
                action: 'gateway.rolled_back',
                summary: "Rolled back {$adapter->label()} configuration to snapshot v{$history->version}",
                actor: $actor,
                subject: $setting,
                newValues: ['provider_code' => $history->provider_key, 'status' => "v{$public['version']}"]
            );

            return $this->formatPublicProvider($history->provider_key, $setting->fresh());
        });
    }

    /**
     * Resolve the single currently active online gateway and validate it.
     *
     * @return array{
     *   provider_key: string,
     *   environment: string,
     *   setting: IntegrationSetting,
     *   adapter: PaymentGatewayInterface,
     *   credentials: array<string, mixed>
     * }
     */
    public function resolveActiveGateway(): array
    {
        $setting = IntegrationSetting::query()
            ->where('category', 'payment')
            ->where('is_enabled', true)
            ->first();

        if (! $setting) {
            throw ValidationException::withMessages([
                'payment_method' => 'No active online payment gateway is configured. Please use Cash on Service or activate a gateway.',
            ]);
        }

        return $this->resolveSetting($setting);
    }

    /**
     * Safely check whether an enabled, properly configured active gateway is available.
     */
    public function hasUsableActiveGateway(): bool
    {
        try {
            $this->resolveActiveGateway();

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
     * Resolve the specific provider for an existing payment (retaining its original gateway).
     *
     * @return array{
     *   provider_key: string,
     *   environment: string,
     *   setting: IntegrationSetting,
     *   adapter: PaymentGatewayInterface,
     *   credentials: array<string, mixed>
     * }
     */
    public function resolveProviderForPayment(Payment $payment): array
    {
        $providerKey = $payment->gateway_key ?: 'phonepe';

        return $this->resolveProviderByKey($providerKey);
    }

    /**
     * @return array{
     *   provider_key: string,
     *   environment: string,
     *   setting: IntegrationSetting,
     *   adapter: PaymentGatewayInterface,
     *   credentials: array<string, mixed>
     * }
     */
    public function resolveProviderByKey(string $providerKey): array
    {
        $setting = IntegrationSetting::query()
            ->where('category', 'payment')
            ->where('provider_key', $providerKey)
            ->first();

        if (! $setting) {
            throw ValidationException::withMessages([
                'provider_key' => "Payment gateway '{$providerKey}' is not configured.",
            ]);
        }

        return $this->resolveSetting($setting);
    }

    /**
     * @return array{
     *   provider_key: string,
     *   environment: string,
     *   setting: IntegrationSetting,
     *   adapter: PaymentGatewayInterface,
     *   credentials: array<string, mixed>
     * }
     */
    protected function resolveSetting(IntegrationSetting $setting): array
    {
        $adapter = $this->adapter($setting->provider_key);
        $public = is_array($setting->public_config) ? $setting->public_config : [];
        $environment = (string) ($public['environment'] ?? 'sandbox');
        $credState = $this->readCredentialsSafely($setting, $setting->provider_key);
        if ($credState['unreadable']) {
            throw ValidationException::withMessages([
                'payment_method' => "{$adapter->label()} stored credentials could not be decrypted and require reconfiguration.",
            ]);
        }
        $creds = $credState['credentials'];

        $errors = $adapter->validateCredentials($creds, $environment);
        if ($errors !== []) {
            throw ValidationException::withMessages([
                'payment_method' => "{$adapter->label()} configuration is incomplete or invalid: ".reset($errors),
            ]);
        }

        return [
            'provider_key' => $setting->provider_key,
            'environment' => $environment,
            'setting' => $setting,
            'adapter' => $adapter,
            'credentials' => $creds,
        ];
    }

    protected function recordHistory(IntegrationSetting $setting, string $action, User $actor): void
    {
        $public = is_array($setting->public_config) ? $setting->public_config : [];
        $credState = $this->readCredentialsSafely($setting, $setting->provider_key);

        IntegrationSettingHistory::query()->create([
            'integration_setting_id' => $setting->id,
            'provider_key' => $setting->provider_key,
            'version' => (int) ($public['version'] ?? 1),
            'environment' => (string) ($public['environment'] ?? 'sandbox'),
            'is_enabled' => (bool) $setting->is_enabled,
            'is_active' => (bool) $setting->is_enabled,
            'public_config' => $public,
            'encrypted_credentials' => $credState['unreadable'] ? [] : $credState['credentials'],
            'connection_test_status' => $public['last_test_status'] ?? null,
            'connection_test_message' => $public['last_test_message'] ?? null,
            'action' => $action,
            'updated_by' => $actor->id,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatPublicProvider(string $providerKey, ?IntegrationSetting $setting): array
    {
        $adapter = $this->adapter($providerKey);
        $public = is_array($setting?->public_config) ? $setting->public_config : [];
        $credState = $this->readCredentialsSafely($setting, $providerKey);
        $creds = $credState['credentials'];
        $unreadable = $credState['unreadable'];
        $environment = (string) ($public['environment'] ?? 'sandbox');
        $validationErrors = $unreadable
            ? ['Stored credentials could not be decrypted and require reconfiguration.']
            : $adapter->validateCredentials($creds, $environment);

        $masked = [];
        if (! $unreadable) {
            foreach ($creds as $k => $v) {
                $masked[$k] = $this->maskSecret((string) $v);
            }
        }

        return [
            'provider_key' => $providerKey,
            'label' => $adapter->label(),
            'is_enabled' => (bool) ($setting?->is_enabled ?? false),
            'is_active' => (bool) ($setting?->is_enabled ?? false),
            'is_default' => (bool) ($setting?->is_default ?? false),
            'environment' => $environment,
            'version' => (int) ($public['version'] ?? 1),
            'callback_url' => $public['callback_url'] ?? null,
            'webhook_url' => url("/api/v1/webhooks/{$providerKey}"),
            'has_credentials' => ! $unreadable && $validationErrors === [],
            'credentials_unreadable' => $unreadable,
            'credential_errors' => $validationErrors,
            'masked_fields' => $masked,
            'last_test_status' => $public['last_test_status'] ?? null,
            'last_test_message' => $public['last_test_message'] ?? null,
            'last_test_environment' => $public['last_test_environment'] ?? null,
            'last_tested_at' => $public['last_tested_at'] ?? null,
            'updated_at' => $setting?->updated_at?->toIso8601String(),
        ];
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

    /**
     * @return array{credentials: array<string, mixed>, unreadable: bool}
     */
    protected function readCredentialsSafely(IntegrationSetting|IntegrationSettingHistory|null $record, string $providerKey): array
    {
        if (! $record) {
            return ['credentials' => [], 'unreadable' => false];
        }

        try {
            $creds = $record->encrypted_credentials;

            return [
                'credentials' => is_array($creds) ? $creds : [],
                'unreadable' => false,
            ];
        } catch (DecryptException) {
            Log::warning('Payment gateway encrypted credentials could not be decrypted and require reconfiguration.', [
                'provider_key' => $providerKey,
            ]);

            return ['credentials' => [], 'unreadable' => true];
        }
    }

    protected function isMaskedPlaceholder(string $value): bool
    {
        return preg_match('/^\*{4,}/', trim($value)) === 1;
    }

    protected function forgetCache(): void
    {
        Cache::forget(self::PUBLIC_CACHE_KEY);
    }
}
