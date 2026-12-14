<?php

namespace App\Services\Auth;

use App\Enums\AuthAuditStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\User;
use App\Services\Otp\OtpService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AuthService
{
    private const MAX_PROVIDER_CODE_RETRIES = 5;

    public function __construct(
        private readonly OtpService $otpService,
        private readonly AuthAuditService $audit,
    ) {}

    /**
     * Register a new Customer atomically with server-side OTP consumption.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{user: User, token: ?string, profile: CustomerProfile}
     */
    public function registerCustomer(
        string $phone,
        string $otp,
        OtpChannel $channel,
        array $attributes,
        string $deviceName = 'flutter-android',
        ?string $ipAddress = null,
        ?string $userAgent = null,
        bool $issueToken = true,
    ): array {
        if (User::withTrashed()->where('phone', $phone)->exists()) {
            throw new ConflictHttpException('An account with this phone number already exists.');
        }

        return $this->otpService->verifyAndConsume(
            identifier: $phone,
            code: $otp,
            channel: $channel,
            purpose: OtpPurpose::Register,
            onVerified: function () use ($phone, $channel, $attributes, $deviceName, $ipAddress, $userAgent, $issueToken) {
                if (User::withTrashed()->where('phone', $phone)->lockForUpdate()->exists()) {
                    throw new ConflictHttpException('An account with this phone number already exists.');
                }

                $user = User::create([
                    'name' => $attributes['name'],
                    'email' => $attributes['email'] ?? null,
                    'phone' => $phone,
                    'phone_verified_at' => now(),
                    'status' => UserStatus::Active,
                    'last_login_at' => now(),
                ]);

                $user->assignRole('customer');

                $profile = CustomerProfile::create([
                    'user_id' => $user->id,
                    'alternate_phone' => $attributes['alternate_phone'] ?? null,
                    'gender' => $attributes['gender'] ?? null,
                    'dob' => $attributes['dob'] ?? null,
                ]);

                $token = $issueToken
                    ? $user->createToken($deviceName, ['customer'])->plainTextToken
                    : null;

                $this->audit->record(
                    event: 'customer_registered',
                    authMethod: $this->authMethodFor($channel),
                    status: AuthAuditStatus::Success,
                    identifier: $phone,
                    userId: $user->id,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );

                return [
                    'user' => $user->load(['roles', 'customerProfile']),
                    'token' => $token,
                    'profile' => $profile,
                ];
            },
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /**
     * Register a new Mistri (pending Admin verification) atomically with OTP consumption.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{user: User, token: string, profile: MistriProfile}
     */
    public function registerMistri(
        string $phone,
        string $otp,
        OtpChannel $channel,
        array $attributes,
        string $deviceName = 'flutter-android',
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        if (User::withTrashed()->where('phone', $phone)->exists()) {
            throw new ConflictHttpException('An account with this phone number already exists.');
        }

        return $this->otpService->verifyAndConsume(
            identifier: $phone,
            code: $otp,
            channel: $channel,
            purpose: OtpPurpose::Register,
            onVerified: function () use ($phone, $channel, $attributes, $deviceName, $ipAddress, $userAgent) {
                if (User::withTrashed()->where('phone', $phone)->lockForUpdate()->exists()) {
                    throw new ConflictHttpException('An account with this phone number already exists.');
                }

                $user = User::create([
                    'name' => $attributes['name'],
                    'phone' => $phone,
                    'phone_verified_at' => now(),
                    'status' => UserStatus::Active,
                    'last_login_at' => now(),
                ]);

                $user->assignRole('mistri');

                $profile = $this->createMistriProfileWithRetry($user->id, $attributes);

                $token = $user->createToken($deviceName, ['mistri'])->plainTextToken;

                $this->audit->record(
                    event: 'mistri_registered',
                    authMethod: $this->authMethodFor($channel),
                    status: AuthAuditStatus::Success,
                    identifier: $phone,
                    userId: $user->id,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );

                return [
                    'user' => $user->load(['roles', 'mistriProfile']),
                    'token' => $token,
                    'profile' => $profile,
                ];
            },
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /**
     * Log in an existing Customer or Mistri atomically with server-side OTP consumption.
     *
     * @return array{user: User, token: string}
     */
    public function loginWithPhoneOtp(
        string $phone,
        string $otp,
        OtpChannel $channel,
        string $expectedRole,
        string $deviceName = 'flutter-android',
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return $this->otpService->verifyAndConsume(
            identifier: $phone,
            code: $otp,
            channel: $channel,
            purpose: OtpPurpose::Login,
            onVerified: function () use ($phone, $channel, $expectedRole, $deviceName, $ipAddress, $userAgent) {
                $user = User::query()->where('phone', $phone)->lockForUpdate()->first();

                if ($user === null) {
                    throw new AuthenticationException('Invalid credentials or account not registered.');
                }

                if ($user->status !== UserStatus::Active) {
                    throw new AuthorizationException('Account is not active.');
                }

                $hasExpectedProfile = $expectedRole === 'customer'
                    ? $user->customerProfile()->exists()
                    : $user->mistriProfile()->exists();

                if (! $user->hasRole($expectedRole) || ! $hasExpectedProfile) {
                    throw new AuthorizationException('Account is not authorized for this application.');
                }

                $user->forceFill([
                    'phone_verified_at' => $user->phone_verified_at ?? now(),
                    'last_login_at' => now(),
                ])->save();

                $token = $user->createToken($deviceName, [$expectedRole])->plainTextToken;

                $this->audit->record(
                    event: $expectedRole.'_login',
                    authMethod: $this->authMethodFor($channel),
                    status: AuthAuditStatus::Success,
                    identifier: $phone,
                    userId: $user->id,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );

                $relations = $expectedRole === 'customer'
                    ? ['roles', 'customerProfile']
                    : ['roles', 'mistriProfile'];

                return [
                    'user' => $user->load($relations),
                    'token' => $token,
                ];
            },
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /**
     * Revoke only the current Sanctum access token.
     */
    public function logoutCurrentToken(User $user, ?string $ipAddress = null, ?string $userAgent = null): void
    {
        $user->currentAccessToken()?->delete();

        $this->audit->record(
            event: 'logout',
            authMethod: 'sanctum',
            status: AuthAuditStatus::Success,
            identifier: $user->phone ?? $user->email,
            userId: $user->id,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /**
     * Return safe, non-secret public authentication configuration for mobile/web clients.
     *
     * @return array<string, mixed>
     */
    public function publicConfig(): array
    {
        $settings = IntegrationSetting::query()
            ->where('category', 'auth')
            ->get()
            ->keyBy('provider_key');

        $whatsappEnabled = $settings->has('whatsapp_otp')
            ? (bool) $settings['whatsapp_otp']->is_enabled
            : true;
        $emailEnabled = $settings->has('email_password')
            ? (bool) $settings['email_password']->is_enabled
            : false;
        $firebaseEnabled = $settings->has('firebase_otp')
            ? (bool) $settings['firebase_otp']->is_enabled
            : false;
        $smsEnabled = $settings->has('sms_otp')
            ? (bool) $settings['sms_otp']->is_enabled
            : false;

        $enabledMethods = array_values(array_filter([
            $whatsappEnabled ? 'whatsapp_otp' : null,
            $emailEnabled ? 'email_password' : null,
            $firebaseEnabled ? 'firebase_otp' : null,
            $smsEnabled ? 'sms_otp' : null,
        ]));

        $defaultRow = $settings->firstWhere('is_default', true);
        $primaryMethod = ($defaultRow && in_array($defaultRow->provider_key, $enabledMethods, true))
            ? $defaultRow->provider_key
            : ($enabledMethods[0] ?? 'whatsapp_otp');

        return [
            'enabled_methods' => $enabledMethods,
            'primary_method' => $primaryMethod,
            'supported_channels' => [
                OtpChannel::WhatsApp->value,
            ],
            'default_channel' => (string) config('otp.default_channel', OtpChannel::WhatsApp->value),
            'otp' => [
                'length' => (int) config('otp.length', 6),
                'expiry_seconds' => (int) config('otp.expiry_seconds', 300),
                'resend_cooldown_seconds' => (int) config('otp.resend_cooldown_seconds', 60),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createMistriProfileWithRetry(int $userId, array $attributes): MistriProfile
    {
        for ($attempt = 1; $attempt <= self::MAX_PROVIDER_CODE_RETRIES; $attempt++) {
            $code = $this->generateProviderCode();

            try {
                // Use a savepoint so a unique constraint failure on SQLite/MySQL
                // does not poison the surrounding transaction.
                return DB::transaction(function () use ($userId, $code, $attributes) {
                    return MistriProfile::create([
                        'user_id' => $userId,
                        'provider_code' => $code,
                        'bio' => $attributes['bio'] ?? null,
                        'experience_years' => (int) ($attributes['experience_years'] ?? 0),
                        'service_area_summary' => $attributes['service_area_summary'] ?? null,
                        'verification_status' => MistriVerificationStatus::Pending,
                    ]);
                });
            } catch (QueryException $e) {
                if (! $this->isProviderCodeUniqueViolation($e)) {
                    throw $e;
                }
            }
        }

        throw new RuntimeException('Unable to generate a unique Mistri provider code.');
    }

    protected function generateProviderCode(): string
    {
        return 'MST-'.strtoupper(Str::random(8));
    }

    private function isProviderCodeUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? $e->getCode();
        $message = $e->getMessage();

        return (string) $sqlState === '23000'
            && str_contains(mb_strtolower($message), 'provider_code');
    }

    private function authMethodFor(OtpChannel $channel): string
    {
        return match ($channel) {
            OtpChannel::WhatsApp => 'whatsapp_otp',
            OtpChannel::Sms => 'sms_otp',
            OtpChannel::Email => 'email_otp',
        };
    }
}
