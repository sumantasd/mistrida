<?php

namespace App\Services\Otp\Providers;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Models\IntegrationSetting;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use Illuminate\Support\Facades\Http;

class WhatsAppOtpProvider implements OtpProviderInterface
{
    public function send(
        string $identifier,
        string $otp,
        OtpChannel $channel,
        OtpPurpose $purpose
    ): OtpDeliveryResult {
        $setting = IntegrationSetting::query()
            ->where('category', 'auth')
            ->where('provider_key', 'whatsapp_otp')
            ->first();

        $public = is_array($setting?->public_config) ? $setting->public_config : [];
        $creds = is_array($setting?->encrypted_credentials) ? $setting->encrypted_credentials : [];

        $phoneNumberId = trim((string) ($public['phone_number_id'] ?? ''));
        $templateName = trim((string) ($public['template_name'] ?? ''));
        $templateLanguage = trim((string) ($public['template_language'] ?? 'en_US')) ?: 'en_US';
        $timeout = max(3, min(30, (int) ($public['timeout_seconds'] ?? 10)));
        $accessToken = trim((string) ($creds['access_token'] ?? ''));

        if ($phoneNumberId === '' || $templateName === '' || $accessToken === '') {
            throw new OtpDeliveryException('WhatsApp OTP provider is not configured.');
        }

        $recipient = ltrim(preg_replace('/\D+/', '', $identifier) ?? '', '0');

        $response = Http::timeout($timeout)
            ->withToken($accessToken)
            ->acceptJson()
            ->post("https://graph.facebook.com/v21.0/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipient,
                'type' => 'template',
                'template' => [
                    'name' => $templateName,
                    'language' => [
                        'code' => $templateLanguage,
                    ],
                    'components' => [
                        [
                            'type' => 'body',
                            'parameters' => [
                                [
                                    'type' => 'text',
                                    'text' => $otp,
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        if (! $response->successful()) {
            return new OtpDeliveryResult(
                success: false,
                status: 'provider_error',
                providerReference: null,
                errorMessage: 'WhatsApp Cloud API returned HTTP '.$response->status(),
            );
        }

        $messageId = $response->json('messages.0.id');

        return new OtpDeliveryResult(
            success: true,
            status: 'sent',
            providerReference: is_string($messageId) ? $messageId : null,
        );
    }
}
