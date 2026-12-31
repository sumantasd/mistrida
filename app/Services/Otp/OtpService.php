<?php

namespace App\Services\Otp;

use App\Enums\AuthAuditStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\OtpVerification;
use App\Services\Auth\AuthAuditService;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\Providers\DevelopmentOtpProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Throwable;

class OtpService
{
    public function __construct(
        private readonly OtpProviderInterface $provider,
        private readonly AuthAuditService $audit,
    ) {}

    /**
     * Generate a cryptographically secure numeric OTP.
     */
    public function generateCode(?int $length = null): string
    {
        $length ??= (int) config('otp.length', 6);
        $max = (10 ** $length) - 1;

        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    /**
     * Generate, hash, store, and dispatch an OTP with cooldown and superseding rules.
     */
    public function send(
        string $identifier,
        OtpChannel $channel,
        OtpPurpose $purpose,
        ?int $userId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): OtpVerification {
        $normalized = $this->normalizeIdentifier($identifier, $channel);
        $authMethod = $this->authMethodFor($channel);
        $otpSettings = $this->resolveOtpSettings();
        $expirySeconds = $otpSettings['expiry_seconds'];
        $cooldownSeconds = $otpSettings['resend_cooldown_seconds'];
        $maxAttempts = $otpSettings['max_attempts'];
        $plainOtp = $this->generateCode($otpSettings['otp_length']);

        DB::beginTransaction();

        try {
            $latest = OtpVerification::query()
                ->where('identifier', $normalized)
                ->where('channel', $channel->value)
                ->where('purpose', $purpose->value)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($latest !== null && $latest->resend_available_at->isFuture()) {
                $retryAfter = max(1, (int) ceil(now()->diffInSeconds($latest->resend_available_at, false)));

                $this->audit->record(
                    event: 'otp_cooldown_blocked',
                    authMethod: $authMethod,
                    status: AuthAuditStatus::Blocked,
                    identifier: $normalized,
                    userId: $userId,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    meta: ['purpose' => $purpose->value, 'retry_after' => $retryAfter],
                );

                DB::commit();

                throw new OtpCooldownException($retryAfter);
            }

            OtpVerification::query()
                ->where('identifier', $normalized)
                ->where('channel', $channel->value)
                ->where('purpose', $purpose->value)
                ->whereNull('verified_at')
                ->where('expires_at', '>', now())
                ->update([
                    'expires_at' => now()->subSecond(),
                    'provider_status' => 'superseded',
                ]);

            $otpRecord = OtpVerification::create([
                'user_id' => $userId,
                'identifier' => $normalized,
                'channel' => $channel,
                'purpose' => $purpose,
                'otp_hash' => Hash::make($plainOtp),
                'attempts' => 0,
                'max_attempts' => $maxAttempts,
                'expires_at' => now()->addSeconds($expirySeconds),
                'resend_available_at' => now()->addSeconds($cooldownSeconds),
                'provider_status' => 'pending',
                'ip_address' => $ipAddress,
            ]);

            DB::commit();
        } catch (OtpCooldownException $e) {
            throw $e;
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        try {
            $result = $this->resolveDeliveryProvider($channel, $otpSettings)->send($normalized, $plainOtp, $channel, $purpose);
        } catch (Throwable $e) {
            $this->markDeliveryFailed($otpRecord, $authMethod, $normalized, $userId, $ipAddress, $userAgent, $e->getMessage());
            throw new OtpDeliveryException('Unable to deliver OTP at this time.', previous: $e);
        }

        if (! $result->success) {
            $this->markDeliveryFailed(
                $otpRecord,
                $authMethod,
                $normalized,
                $userId,
                $ipAddress,
                $userAgent,
                $result->errorMessage ?? 'Provider rejected OTP delivery.',
                $result->status,
                $result->providerReference,
            );
            throw new OtpDeliveryException($result->errorMessage ?? 'Unable to deliver OTP at this time.');
        }

        $otpRecord->update([
            'provider_reference' => $result->providerReference,
            'provider_status' => $result->status,
        ]);

        $this->audit->record(
            event: 'otp_sent',
            authMethod: $authMethod,
            status: AuthAuditStatus::Success,
            identifier: $normalized,
            userId: $userId,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            meta: ['purpose' => $purpose->value, 'provider_status' => $result->status],
        );

        return $otpRecord->fresh();
    }

    /**
     * Verify an OTP atomically without executing an external callback.
     */
    public function verify(
        string $identifier,
        string $code,
        OtpChannel $channel,
        OtpPurpose $purpose,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): OtpVerification {
        return $this->verifyAndConsume(
            identifier: $identifier,
            code: $code,
            channel: $channel,
            purpose: $purpose,
            onVerified: static fn (OtpVerification $otp): OtpVerification => $otp->fresh(),
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }

    /**
     * Atomically verify & consume an OTP and execute the authentication callback
     * in the same database transaction. Failed OTP attempts are committed so
     * counters persist, while callback failures roll back OTP consumption.
     *
     * @template TReturn
     *
     * @param  callable(OtpVerification): TReturn  $onVerified
     * @return TReturn
     */
    public function verifyAndConsume(
        string $identifier,
        string $code,
        OtpChannel $channel,
        OtpPurpose $purpose,
        callable $onVerified,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): mixed {
        $normalized = $this->normalizeIdentifier($identifier, $channel);
        $authMethod = $this->authMethodFor($channel);

        DB::beginTransaction();

        try {
            $otpRecord = OtpVerification::query()
                ->where('identifier', $normalized)
                ->where('channel', $channel->value)
                ->where('purpose', $purpose->value)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($otpRecord === null) {
                $this->audit->record(
                    event: 'otp_verification_failed',
                    authMethod: $authMethod,
                    status: AuthAuditStatus::Failed,
                    identifier: $normalized,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    meta: ['purpose' => $purpose->value, 'reason' => 'invalid_or_missing'],
                );
                DB::commit();

                throw new OtpVerificationException('Invalid or expired OTP.');
            }

            if ($otpRecord->verified_at !== null) {
                $this->audit->record(
                    event: 'otp_verification_failed',
                    authMethod: $authMethod,
                    status: AuthAuditStatus::Failed,
                    identifier: $normalized,
                    userId: $otpRecord->user_id,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    meta: ['purpose' => $purpose->value, 'reason' => 'already_consumed'],
                );
                DB::commit();

                throw new OtpVerificationException('Invalid or expired OTP.');
            }

            if ($otpRecord->expires_at->lte(now())) {
                $this->audit->record(
                    event: 'otp_verification_failed',
                    authMethod: $authMethod,
                    status: AuthAuditStatus::Failed,
                    identifier: $normalized,
                    userId: $otpRecord->user_id,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    meta: ['purpose' => $purpose->value, 'reason' => 'expired'],
                );
                DB::commit();

                throw new OtpVerificationException('Invalid or expired OTP.');
            }

            if ($otpRecord->attempts >= $otpRecord->max_attempts) {
                $this->audit->record(
                    event: 'otp_verification_failed',
                    authMethod: $authMethod,
                    status: AuthAuditStatus::Blocked,
                    identifier: $normalized,
                    userId: $otpRecord->user_id,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    meta: ['purpose' => $purpose->value, 'reason' => 'max_attempts_exceeded'],
                );
                DB::commit();

                throw new OtpVerificationException('Maximum OTP verification attempts exceeded.');
            }

            $otpRecord->increment('attempts');

            if (! Hash::check($code, $otpRecord->otp_hash)) {
                $this->audit->record(
                    event: 'otp_verification_failed',
                    authMethod: $authMethod,
                    status: AuthAuditStatus::Failed,
                    identifier: $normalized,
                    userId: $otpRecord->user_id,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    meta: ['purpose' => $purpose->value, 'reason' => 'mismatch'],
                );
                DB::commit();

                throw new OtpVerificationException('Invalid or expired OTP.');
            }

            $otpRecord->forceFill([
                'verified_at' => now(),
            ])->save();

            $this->audit->record(
                event: 'otp_verified',
                authMethod: $authMethod,
                status: AuthAuditStatus::Success,
                identifier: $normalized,
                userId: $otpRecord->user_id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                meta: ['purpose' => $purpose->value],
            );

            $result = $onVerified($otpRecord);

            DB::commit();

            return $result;
        } catch (OtpVerificationException $e) {
            throw $e;
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private function markDeliveryFailed(
        OtpVerification $otpRecord,
        string $authMethod,
        string $identifier,
        ?int $userId,
        ?string $ipAddress,
        ?string $userAgent,
        string $errorMessage,
        string $status = 'failed',
        ?string $providerReference = null
    ): void {
        $otpRecord->update([
            'expires_at' => now()->subSecond(),
            'provider_status' => $status,
            'provider_reference' => $providerReference,
        ]);

        $this->audit->record(
            event: 'otp_delivery_failed',
            authMethod: $authMethod,
            status: AuthAuditStatus::Failed,
            identifier: $identifier,
            userId: $userId,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            meta: ['error' => mb_substr($errorMessage, 0, 200)],
        );
    }

    private function normalizeIdentifier(string $identifier, OtpChannel $channel): string
    {
        $trimmed = trim($identifier);

        return $channel === OtpChannel::Email ? mb_strtolower($trimmed) : $trimmed;
    }

    private function authMethodFor(OtpChannel $channel): string
    {
        return match ($channel) {
            OtpChannel::WhatsApp => 'whatsapp_otp',
            OtpChannel::Sms => 'sms_otp',
            OtpChannel::Email => 'email_otp',
        };
    }

    /**
     * @param  array{development_mode: bool, whatsapp_otp_enabled: bool, msg91_otp_enabled: bool}  $otpSettings
     */
    private function resolveDeliveryProvider(OtpChannel $channel, array $otpSettings): OtpProviderInterface
    {
        if (! ($this->provider instanceof DevelopmentOtpProvider)) {
            return $this->provider;
        }

        if ($otpSettings['development_mode']) {
            return $this->provider;
        }

        $factory = app(OtpProviderFactory::class);

        return match ($channel) {
            OtpChannel::WhatsApp => $otpSettings['whatsapp_otp_enabled'] ? $factory->make('whatsapp') : $this->provider,
            OtpChannel::Sms => $otpSettings['msg91_otp_enabled'] ? $factory->make('msg91') : $this->provider,
            default => $this->provider,
        };
    }

    /**
     * @return array{otp_length: int, expiry_seconds: int, resend_cooldown_seconds: int, max_attempts: int, development_mode: bool, whatsapp_otp_enabled: bool, msg91_otp_enabled: bool}
     */
    private function resolveOtpSettings(): array
    {
        $rows = Schema::hasTable('system_settings')
            ? DB::table('system_settings')->where('group', 'auth_otp')->pluck('value', 'key')->all()
            : [];

        return [
            'otp_length' => isset($rows['otp_length']) && is_numeric($rows['otp_length'])
                ? max(4, min(8, (int) $rows['otp_length']))
                : (int) config('otp.length', 6),
            'expiry_seconds' => isset($rows['expiry_seconds']) && is_numeric($rows['expiry_seconds'])
                ? max(60, (int) $rows['expiry_seconds'])
                : (int) config('otp.expiry_seconds', 300),
            'resend_cooldown_seconds' => isset($rows['resend_cooldown_seconds']) && is_numeric($rows['resend_cooldown_seconds'])
                ? max(15, (int) $rows['resend_cooldown_seconds'])
                : (int) config('otp.resend_cooldown_seconds', 60),
            'max_attempts' => isset($rows['max_attempts']) && is_numeric($rows['max_attempts'])
                ? max(1, (int) $rows['max_attempts'])
                : (int) config('otp.max_attempts', 5),
            'development_mode' => isset($rows['development_mode'])
                ? filter_var($rows['development_mode'], FILTER_VALIDATE_BOOLEAN)
                : ((string) config('otp.driver', 'development') === 'development'),
            'whatsapp_otp_enabled' => isset($rows['whatsapp_otp_enabled'])
                ? filter_var($rows['whatsapp_otp_enabled'], FILTER_VALIDATE_BOOLEAN)
                : false,
            'msg91_otp_enabled' => isset($rows['msg91_otp_enabled'])
                ? filter_var($rows['msg91_otp_enabled'], FILTER_VALIDATE_BOOLEAN)
                : false,
        ];
    }
}
