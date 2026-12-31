<?php

namespace App\Services\Otp\Providers;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Models\IntegrationSetting;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use Illuminate\Support\Facades\Http;

class Msg91OtpProvider implements OtpProviderInterface
{
    public function send(
        string $identifier,
        string $otp,
        OtpChannel $channel,
        OtpPurpose $purpose
    ): OtpDeliveryResult {
        $setting = IntegrationSetting::query()
            ->where('category', 'auth')
            ->where('provider_key', 'msg91_otp')
            ->first();

        $public = is_array($setting?->public_config) ? $setting->public_config : [];
        $creds = is_array($setting?->encrypted_credentials) ? $setting->encrypted_credentials : [];

        $templateId = trim((string) ($public['template_id'] ?? ''));
        $senderId = trim((string) ($public['sender_id'] ?? ''));
        $timeout = max(3, min(30, (int) ($public['timeout_seconds'] ?? 10)));
        $authKey = trim((string) ($creds['auth_key'] ?? ''));

        if ($templateId === '' || $authKey === '') {
            throw new OtpDeliveryException('MSG91 OTP provider is not configured.');
        }

        $mobile = preg_replace('/\D+/', '', $identifier) ?? '';

        $payload = [
            'template_id' => $templateId,
            'mobile' => $mobile,
            'otp' => $otp,
        ];

        if ($senderId !== '') {
            $payload['sender'] = $senderId;
        }

        $response = Http::timeout($timeout)
            ->withHeaders([
                'authkey' => $authKey,
                'Content-Type' => 'application/json',
            ])
            ->post('https://control.msg91.com/api/v5/otp', $payload);

        if (! $response->successful() || strtolower((string) $response->json('type')) === 'error') {
            return new OtpDeliveryResult(
                success: false,
                status: 'provider_error',
                providerReference: null,
                errorMessage: 'MSG91 OTP API returned HTTP '.$response->status(),
            );
        }

        $requestId = $response->json('request_id');

        return new OtpDeliveryResult(
            success: true,
            status: 'sent',
            providerReference: is_string($requestId) ? $requestId : null,
        );
    }
}
