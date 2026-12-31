<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Http\Controllers\Api\V1\BaseApiController;
use App\Http\Requests\Api\V1\Auth\RequestOtpRequest;
use App\Http\Requests\Api\V1\Auth\VerifyOtpRequest;
use App\Services\Admin\SystemSettingsService;
use App\Services\Otp\OtpService;
use Illuminate\Http\JsonResponse;

class OtpController extends BaseApiController
{
    public function request(RequestOtpRequest $request, OtpService $otpService, SystemSettingsService $settingsService): JsonResponse
    {
        $phone = $request->string('phone')->toString();
        $channel = OtpChannel::from($request->string('channel')->toString());
        $purpose = OtpPurpose::from($request->string('purpose')->toString());

        $authSettings = $settingsService->getAuthOtpSettings();
        if (! $this->isChannelEnabled($channel, $authSettings)) {
            return $this->error('OTP authentication is currently disabled.', 403);
        }

        try {
            $otpService->send(
                identifier: $phone,
                channel: $channel,
                purpose: $purpose,
                userId: null,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (OtpCooldownException $e) {
            return $this->error(
                message: 'Please wait before requesting another OTP.',
                status: 429,
                errors: ['retry_after_seconds' => [$e->retryAfterSeconds]],
            );
        } catch (OtpDeliveryException) {
            return $this->error(
                message: 'Unable to deliver OTP at this time. Please try again later.',
                status: 503,
            );
        }

        return $this->success(
            data: [
                'channel' => $channel->value,
                'purpose' => $purpose->value,
                'expires_in_seconds' => (int) ($authSettings['expiry_seconds'] ?? config('otp.expiry_seconds', 300)),
                'resend_cooldown_seconds' => (int) ($authSettings['resend_cooldown_seconds'] ?? config('otp.resend_cooldown_seconds', 60)),
            ],
            message: 'If the provided details are eligible, an OTP has been dispatched.',
        );
    }

    public function verify(VerifyOtpRequest $request, OtpService $otpService, SystemSettingsService $settingsService): JsonResponse
    {
        $phone = $request->string('phone')->toString();
        $channel = OtpChannel::from($request->string('channel')->toString());
        $purpose = OtpPurpose::from($request->string('purpose')->toString());
        $otp = $request->string('otp')->toString();

        $authSettings = $settingsService->getAuthOtpSettings();
        if (! $this->isChannelEnabled($channel, $authSettings)) {
            return $this->error('OTP authentication is currently disabled.', 403);
        }

        try {
            $otpService->verify(
                identifier: $phone,
                code: $otp,
                channel: $channel,
                purpose: $purpose,
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (OtpVerificationException) {
            return $this->error(
                message: 'Invalid or expired OTP.',
                status: 422,
            );
        }

        return $this->success(
            data: [
                'verified' => true,
                'channel' => $channel->value,
                'purpose' => $purpose->value,
            ],
            message: 'OTP verified successfully.',
        );
    }

    /**
     * @param  array<string, mixed>  $authSettings
     */
    private function isChannelEnabled(OtpChannel $channel, array $authSettings): bool
    {
        if (! ($authSettings['otp_enabled'] ?? false)) {
            return false;
        }

        return match ($channel) {
            OtpChannel::WhatsApp => (bool) ($authSettings['whatsapp_otp_enabled'] ?? false),
            OtpChannel::Sms => (bool) ($authSettings['msg91_otp_enabled'] ?? false),
            OtpChannel::Email => false,
        };
    }
}
