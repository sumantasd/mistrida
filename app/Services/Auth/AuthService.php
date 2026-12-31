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
use App\Services\Admin\SystemSettingsService;
use App\Services\Otp\OtpService;
use App\Services\Otp\Providers\FirebasePhoneAuthProvider;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
     * Authenticate Customer or Mistri using Mobile Number + Password.
     *
     * @return array{user: User, token: string}
     */
    public function loginWithPassword(
        string $phone,
        string $password,
        string $expectedRole,
        string $deviceName = 'flutter-android',
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $authSettings = app(SystemSettingsService::class)->getAuthOtpSettings();
        if (! ($authSettings['password_login_enabled'] ?? true)) {
            throw new AuthorizationException('Password login is currently disabled by Admin.');
        }

        $user = $this->findUserByPhoneCandidates($phone);

        if ($user === null || ! is_string($user->password) || $user->password === '' || ! Hash::check($password, $user->password)) {
            $this->audit->record(
                event: $expectedRole.'_login',
                authMethod: 'password',
                status: AuthAuditStatus::Failed,
                identifier: $phone,
                userId: $user?->id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            );

            throw new AuthenticationException('Invalid mobile number or password.');
        }

        if ($this->isAdminAccount($user)) {
            $this->audit->record(
                event: $expectedRole.'_login',
                authMethod: 'password',
                status: AuthAuditStatus::Blocked,
                identifier: $phone,
                userId: $user->id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            );

            throw new AuthorizationException('Account is not authorized for this application.');
        }

        if ($user->status !== UserStatus::Active) {
            $this->audit->record(
                event: $expectedRole.'_login',
                authMethod: 'password',
                status: AuthAuditStatus::Blocked,
                identifier: $phone,
                userId: $user->id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            );

            throw new AuthorizationException('Account is not active.');
        }

        $hasExpectedProfile = $expectedRole === 'customer'
            ? $user->customerProfile()->exists()
            : $user->mistriProfile()->exists();

        if (! $user->hasRole($expectedRole) || ! $hasExpectedProfile) {
            throw new AuthorizationException('Account is not authorized for this application.');
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken($deviceName, [$expectedRole])->plainTextToken;

        $this->audit->record(
            event: $expectedRole.'_login',
            authMethod: 'password',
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
    }

    /**
     * Initiate a secure password reset token without leaking account existence.
     */
    public function requestPasswordReset(
        string $phone,
        ?string $expectedRole = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $user = $this->findUserByPhoneCandidates($phone);
        if ($user === null || $this->isAdminAccount($user) || $user->status !== UserStatus::Active) {
            return;
        }

        if ($expectedRole !== null && ! $user->hasRole($expectedRole)) {
            return;
        }

        if (! is_string($user->email) || trim($user->email) === '') {
            return;
        }

        $plainToken = Str::random(64);
        $resetKey = $user->phone ?: $phone;

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $resetKey],
            [
                'token' => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        $user->notify(new ResetPasswordNotification($plainToken));

        $this->audit->record(
            event: 'password_reset_requested',
            authMethod: 'password_reset',
            status: AuthAuditStatus::Success,
            identifier: $resetKey,
            userId: $user->id,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /**
     * Complete password reset using a valid non-expired token and revoke active tokens.
     */
    public function resetPasswordWithToken(
        string $phone,
        string $token,
        string $newPassword,
        ?string $expectedRole = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $user = $this->findUserByPhoneCandidates($phone);

        if ($user === null || $this->isAdminAccount($user)) {
            throw ValidationException::withMessages([
                'token' => 'Invalid or expired password reset token.',
            ]);
        }

        if ($expectedRole !== null && ! $user->hasRole($expectedRole)) {
            throw ValidationException::withMessages([
                'token' => 'Invalid or expired password reset token.',
            ]);
        }

        if ($user->status !== UserStatus::Active) {
            throw new AuthorizationException('Account is not active.');
        }

        $candidates = array_values(array_unique(array_filter([
            $user->phone,
            $phone,
        ])));

        $record = DB::table('password_reset_tokens')
            ->whereIn('email', $candidates)
            ->first();

        if (! $record || ! is_string($record->token) || ! Hash::check($token, $record->token)) {
            throw ValidationException::withMessages([
                'token' => 'Invalid or expired password reset token.',
            ]);
        }

        $createdAt = $record->created_at ? \Carbon\CarbonImmutable::parse($record->created_at) : null;
        if (! $createdAt || $createdAt->lt(now()->subMinutes(15))) {
            DB::table('password_reset_tokens')->whereIn('email', $candidates)->delete();

            throw ValidationException::withMessages([
                'token' => 'Password reset token has expired. Please request a new one.',
            ]);
        }

        DB::transaction(function () use ($user, $newPassword, $candidates): void {
            $user->forceFill([
                'password' => Hash::make($newPassword),
            ])->save();

            // Revoke all existing Sanctum API tokens after password reset.
            $user->tokens()->delete();

            DB::table('password_reset_tokens')->whereIn('email', $candidates)->delete();
        });

        $this->audit->record(
            event: 'password_reset_completed',
            authMethod: 'password_reset',
            status: AuthAuditStatus::Success,
            identifier: $user->phone ?? $phone,
            userId: $user->id,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    protected function findUserByPhoneCandidates(string $normalizedPhone): ?User
    {
        $digits = preg_replace('/\D+/', '', $normalizedPhone) ?? '';
        $candidates = [$normalizedPhone];

        if (str_starts_with($digits, '91') && strlen($digits) === 12) {
            $tenDigit = substr($digits, 2);
            $candidates[] = $tenDigit;
            $candidates[] = '+91'.$tenDigit;
        }

        return User::query()
            ->whereIn('phone', array_values(array_unique($candidates)))
            ->first();
    }

    protected function isAdminAccount(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin', 'staff']);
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
     * Authenticate Customer or Mistri using a server-verified Firebase Phone Auth ID token.
     *
     * @return array{user: User, token: string}
     */
    public function loginWithFirebaseToken(
        string $idToken,
        string $expectedRole,
        string $deviceName = 'flutter-android',
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $authSettings = app(SystemSettingsService::class)->getAuthOtpSettings();
        if (! ($authSettings['otp_enabled'] ?? false) || ! ($authSettings['firebase_otp_enabled'] ?? false)) {
            throw new AuthorizationException('Firebase Phone Authentication is currently disabled.');
        }

        $verified = app(FirebasePhoneAuthProvider::class)->verifyIdToken($idToken);
        $user = $this->findUserByPhoneCandidates($verified['phone']);

        if ($user === null) {
            throw new AuthenticationException('Account not registered for this mobile number.');
        }

        if ($this->isAdminAccount($user)) {
            throw new AuthorizationException('Account is not authorized for this application.');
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
            authMethod: 'firebase_otp',
            status: AuthAuditStatus::Success,
            identifier: $verified['phone'],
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
    }

    /**
     * Register a Customer using Mobile + Password when OTP is disabled.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{user: User, token: string, profile: CustomerProfile}
     */
    public function registerCustomerWithPassword(
        array $attributes,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $authSettings = app(SystemSettingsService::class)->getAuthOtpSettings();
        if (! ($authSettings['password_login_enabled'] ?? true)) {
            throw new AuthorizationException('Password registration is currently disabled.');
        }

        $phone = (string) $attributes['phone'];
        if ($this->findUserByPhoneCandidates($phone) !== null) {
            throw new ConflictHttpException('An account with this mobile number already exists.');
        }

        return DB::transaction(function () use ($attributes, $phone, $ipAddress, $userAgent) {
            $user = User::create([
                'name' => $attributes['name'],
                'phone' => $phone,
                'email' => $attributes['email'] ?? null,
                'password' => Hash::make((string) $attributes['password']),
                'status' => UserStatus::Active,
            ]);

            $user->assignRole('customer');

            $profile = CustomerProfile::create([
                'user_id' => $user->id,
                'alternate_phone' => $attributes['alternate_phone'] ?? null,
                'gender' => $attributes['gender'] ?? null,
                'dob' => $attributes['dob'] ?? null,
            ]);

            $token = $user->createToken($attributes['device_name'] ?? 'flutter-android', ['customer'])->plainTextToken;

            $this->audit->record(
                event: 'customer_registered',
                authMethod: 'password',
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
        });
    }

    /**
     * Register a Mistri Partner using Mobile + Password when OTP is disabled.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{user: User, token: string, profile: MistriProfile}
     */
    public function registerMistriWithPassword(
        array $attributes,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $authSettings = app(SystemSettingsService::class)->getAuthOtpSettings();
        if (! ($authSettings['password_login_enabled'] ?? true)) {
            throw new AuthorizationException('Password registration is currently disabled.');
        }

        $phone = (string) $attributes['phone'];
        if ($this->findUserByPhoneCandidates($phone) !== null) {
            throw new ConflictHttpException('An account with this mobile number already exists.');
        }

        return DB::transaction(function () use ($attributes, $phone, $ipAddress, $userAgent) {
            $user = User::create([
                'name' => $attributes['name'],
                'phone' => $phone,
                'email' => $attributes['email'] ?? null,
                'password' => Hash::make((string) $attributes['password']),
                'status' => UserStatus::Active,
            ]);

            $user->assignRole('mistri');
            $profile = $this->createMistriProfileWithRetry($user->id, $attributes);

            $token = $user->createToken($attributes['device_name'] ?? 'flutter-android', ['mistri'])->plainTextToken;

            $this->audit->record(
                event: 'mistri_registered',
                authMethod: 'password',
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
        });
    }

    /**
     * Return safe, non-secret public authentication configuration for mobile/web clients.
     *
     * @return array<string, mixed>
     */
    public function publicConfig(): array
    {
        $auth = app(SystemSettingsService::class)->getAuthOtpSettings();
        $passwordEnabled = (bool) ($auth['password_login_enabled'] ?? true);
        $otpEnabled = (bool) ($auth['otp_enabled'] ?? false);

        $whatsappEnabled = $otpEnabled && (bool) ($auth['whatsapp_otp_enabled'] ?? false);
        $firebaseEnabled = $otpEnabled && (bool) ($auth['firebase_otp_enabled'] ?? false);
        $msg91Enabled = $otpEnabled && (bool) ($auth['msg91_otp_enabled'] ?? false);

        $defaultOtpProvider = $otpEnabled ? ($auth['default_otp_provider'] ?? null) : null;
        if ($defaultOtpProvider !== null) {
            $providerActive = match ($defaultOtpProvider) {
                'whatsapp' => $whatsappEnabled,
                'firebase' => $firebaseEnabled,
                'msg91' => $msg91Enabled,
                default => false,
            };
            if (! $providerActive) {
                $defaultOtpProvider = null;
            }
        }

        $enabledMethods = array_values(array_filter([
            $passwordEnabled ? 'password' : null,
            $whatsappEnabled ? 'whatsapp_otp' : null,
            $firebaseEnabled ? 'firebase_otp' : null,
            $msg91Enabled ? 'msg91_otp' : null,
        ]));

        $primaryMethod = match (true) {
            $defaultOtpProvider === 'whatsapp' => 'whatsapp_otp',
            $defaultOtpProvider === 'firebase' => 'firebase_otp',
            $defaultOtpProvider === 'msg91' => 'msg91_otp',
            $passwordEnabled => 'password',
            default => $enabledMethods[0] ?? 'password',
        };

        $supportedChannels = array_values(array_filter([
            $whatsappEnabled ? OtpChannel::WhatsApp->value : null,
            $msg91Enabled ? OtpChannel::Sms->value : null,
        ]));

        return [
            'password_login_enabled' => $passwordEnabled,
            'otp_enabled' => $otpEnabled,
            'otp_providers' => [
                'whatsapp' => $whatsappEnabled,
                'firebase' => $firebaseEnabled,
                'msg91' => $msg91Enabled,
            ],
            'default_otp_provider' => $defaultOtpProvider,
            'enabled_methods' => $enabledMethods,
            'primary_method' => $primaryMethod,
            'supported_channels' => $supportedChannels,
            'default_channel' => $defaultOtpProvider === 'msg91'
                ? OtpChannel::Sms->value
                : OtpChannel::WhatsApp->value,
            'otp' => [
                'length' => (int) ($auth['otp_length'] ?? config('otp.length', 6)),
                'expiry_seconds' => (int) ($auth['expiry_seconds'] ?? config('otp.expiry_seconds', 300)),
                'resend_cooldown_seconds' => (int) ($auth['resend_cooldown_seconds'] ?? config('otp.resend_cooldown_seconds', 60)),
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
