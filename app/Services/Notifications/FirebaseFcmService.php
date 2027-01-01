<?php

namespace App\Services\Notifications;

use App\Models\IntegrationSetting;
use App\Models\NotificationDeliveryLog;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Admin\ActivityLogger;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class FirebaseFcmService
{
    public const CATEGORY = 'push_notification';
    public const PROVIDER_KEY = 'firebase_fcm';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    public function getSetting(): ?IntegrationSetting
    {
        return IntegrationSetting::query()
            ->where('category', self::CATEGORY)
            ->where('provider_key', self::PROVIDER_KEY)
            ->first();
    }

    public function isEnabled(): bool
    {
        return (bool) ($this->getSetting()?->is_enabled ?? false);
    }

    public function isConfigured(): bool
    {
        $setting = $this->getSetting();
        if (! $setting) {
            return false;
        }

        $credState = $setting->readCredentialsSafely();
        if ($credState['unreadable']) {
            return false;
        }
        $projectId = trim((string) ($setting->public_config['project_id'] ?? ''));
        $creds = $credState['credentials'];
        $clientEmail = trim((string) ($creds['client_email'] ?? ''));
        $privateKey = trim((string) ($creds['private_key'] ?? ''));

        return $projectId !== '' && $clientEmail !== '' && $privateKey !== '';
    }

    public function hasStoredCredentials(): bool
    {
        $setting = $this->getSetting();
        if (! $setting) {
            return false;
        }
        $credState = $setting->readCredentialsSafely();
        $creds = $credState['credentials'];

        return ! $credState['unreadable'] && ! empty($creds['client_email']) && ! empty($creds['private_key']);
    }

    /**
     * Safe status payload for Admin UI (never exposes private_key or raw JSON).
     *
     * @return array<string, mixed>
     */
    public function getPublicStatus(): array
    {
        $setting = $this->getSetting();
        $public = $setting?->public_config ?? [];
        $credState = $setting ? $setting->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
        $creds = $credState['credentials'];
        $email = (string) ($creds['client_email'] ?? ($public['client_email'] ?? ''));

        $lastSuccess = NotificationDeliveryLog::query()
            ->where('channel', 'push')
            ->where('status', 'accepted_by_fcm')
            ->latest('id')
            ->first(['id', 'title', 'sent_at', 'created_at']);

        $lastFailure = NotificationDeliveryLog::query()
            ->where('channel', 'push')
            ->whereIn('status', ['failed', 'device_token_invalid'])
            ->latest('id')
            ->first(['id', 'title', 'error_message', 'failed_at', 'created_at']);

        return [
            'is_enabled' => (bool) ($setting?->is_enabled ?? false),
            'is_configured' => $this->isConfigured(),
            'has_credentials' => $this->hasStoredCredentials(),
            'project_id' => (string) ($public['project_id'] ?? ''),
            'client_email_masked' => $email !== '' ? $this->maskEmail($email) : null,
            'last_tested_at' => $public['last_tested_at'] ?? null,
            'last_test_status' => $public['last_test_status'] ?? null,
            'last_test_message' => $public['last_test_message'] ?? null,
            'last_successful' => $lastSuccess ? [
                'id' => $lastSuccess->id,
                'title' => $lastSuccess->title,
                'at' => ($lastSuccess->sent_at ?? $lastSuccess->created_at)?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ] : null,
            'last_failed' => $lastFailure ? [
                'id' => $lastFailure->id,
                'title' => $lastFailure->title,
                'error' => $lastFailure->error_message,
                'at' => ($lastFailure->failed_at ?? $lastFailure->created_at)?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ] : null,
        ];
    }

    public function saveConfiguration(
        string $projectId,
        ?string $serviceAccountJson,
        User $actor,
        bool $confirmReplace = false,
        ?bool $isEnabled = null
    ): IntegrationSetting {
        $projectId = trim($projectId);
        if ($projectId === '') {
            throw ValidationException::withMessages(['project_id' => 'Firebase Project ID is required.']);
        }

        $existing = $this->getSetting();
        $credState = $existing ? $existing->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
        $credentials = $credState['credentials'];
        $publicConfig = $existing?->public_config ?? [];

        $trimmedJson = trim((string) $serviceAccountJson);
        if ($trimmedJson !== '') {
            if ($this->hasStoredCredentials() && ! $confirmReplace) {
                throw ValidationException::withMessages([
                    'confirm_replace' => 'Please confirm replacing the existing Firebase service account credentials.',
                ]);
            }

            $decoded = json_decode($trimmedJson, true);
            if (! is_array($decoded)) {
                throw ValidationException::withMessages(['service_account_json' => 'Uploaded file is not valid JSON.']);
            }

            if (($decoded['type'] ?? '') !== 'service_account') {
                throw ValidationException::withMessages(['service_account_json' => 'Invalid Firebase JSON: type must be service_account.']);
            }

            $jsonProjectId = trim((string) ($decoded['project_id'] ?? ''));
            $clientEmail = trim((string) ($decoded['client_email'] ?? ''));
            $privateKey = trim((string) ($decoded['private_key'] ?? ''));

            if ($jsonProjectId === '' || $clientEmail === '' || $privateKey === '') {
                throw ValidationException::withMessages([
                    'service_account_json' => 'Service account JSON must contain project_id, client_email, and private_key.',
                ]);
            }

            if ($jsonProjectId !== $projectId) {
                throw ValidationException::withMessages([
                    'project_id' => "Project ID '{$projectId}' does not match service account JSON project_id '{$jsonProjectId}'.",
                ]);
            }

            if (! str_contains($privateKey, 'BEGIN PRIVATE KEY') && ! str_contains($privateKey, 'BEGIN RSA PRIVATE KEY')) {
                throw ValidationException::withMessages([
                    'service_account_json' => 'Service account private_key format is invalid.',
                ]);
            }

            $credentials = [
                'project_id' => $jsonProjectId,
                'client_email' => $clientEmail,
                'private_key' => $privateKey,
                'private_key_id' => (string) ($decoded['private_key_id'] ?? ''),
                'token_uri' => (string) ($decoded['token_uri'] ?? self::TOKEN_URL),
            ];

            $publicConfig['client_email'] = $clientEmail;
            $publicConfig['credentials_updated_at'] = now()->toIso8601String();
        }

        $publicConfig['project_id'] = $projectId;

        $attributes = [
            'is_enabled' => $isEnabled ?? ($existing?->is_enabled ?? false),
            'public_config' => $publicConfig,
            'updated_by' => $actor->id,
        ];
        if (! $credState['unreadable']) {
            $attributes['encrypted_credentials'] = $credentials;
        }

        $setting = IntegrationSetting::query()->updateOrCreate(
            ['category' => self::CATEGORY, 'provider_key' => self::PROVIDER_KEY],
            $attributes
        );

        if ($credState['unreadable'] && $trimmedJson !== '') {
            $setting->replaceUnreadableCredentials($credentials);
            $setting = $setting->fresh();
        }

        $this->activityLogger->log(
            action: 'fcm.configuration_updated',
            summary: "Updated Firebase FCM configuration for project {$projectId}",
            actor: $actor,
            subject: $setting,
            newValues: ['project_id' => $projectId, 'credentials_updated' => $trimmedJson !== '']
        );

        return $setting->fresh();
    }

    public function toggleEnabled(bool $enabled, User $actor): IntegrationSetting
    {
        if ($enabled && ! $this->isConfigured()) {
            throw ValidationException::withMessages([
                'fcm_enabled' => 'Configure Project ID and upload a valid Service Account JSON before enabling Firebase Push Notifications.',
            ]);
        }

        $setting = IntegrationSetting::query()->updateOrCreate(
            ['category' => self::CATEGORY, 'provider_key' => self::PROVIDER_KEY],
            [
                'is_enabled' => $enabled,
                'updated_by' => $actor->id,
            ]
        );

        $this->activityLogger->log(
            action: 'fcm.toggled',
            summary: 'Firebase Push Notifications '.($enabled ? 'enabled' : 'disabled'),
            actor: $actor,
            subject: $setting,
            newValues: ['is_enabled' => $enabled]
        );

        return $setting->fresh();
    }

    /**
     * Test Firebase OAuth2 token acquisition using stored service account credentials.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(User $actor): array
    {
        $setting = $this->getSetting();
        if (! $setting || ! $this->isConfigured()) {
            throw ValidationException::withMessages([
                'fcm' => 'Firebase configuration is incomplete.',
            ]);
        }

        try {
            $token = $this->fetchAccessToken($setting);
            $ok = $token !== '';
            $message = $ok ? 'Firebase OAuth2 connection verified successfully.' : 'Failed to obtain Firebase access token.';
        } catch (\Throwable $e) {
            $ok = false;
            $message = $this->sanitizeError($e->getMessage());
        }

        $public = $setting->public_config ?? [];
        $public['last_tested_at'] = now()->timezone('Asia/Kolkata')->format('d M Y, h:i A');
        $public['last_test_status'] = $ok ? 'success' : 'failed';
        $public['last_test_message'] = $message;

        $setting->update(['public_config' => $public, 'updated_by' => $actor->id]);

        $this->activityLogger->log(
            action: 'fcm.connection_tested',
            summary: "Tested Firebase FCM connection: {$message}",
            actor: $actor,
            subject: $setting,
            newValues: ['ok' => $ok]
        );

        return ['ok' => $ok, 'message' => $message];
    }

    /**
     * Send an FCM HTTP v1 push message to a single Customer or Partner device.
     *
     * @param  array<string, string>  $data
     * @return array{status: string, response: string|null, error: string|null}
     */
    public function sendToDevice(UserDevice $device, string $title, string $body, array $data = [], ?string $imageUrl = null): array
    {
        $setting = $this->getSetting();
        if (! $setting || ! $setting->is_enabled || ! $this->isConfigured()) {
            return [
                'status' => 'failed',
                'response' => null,
                'error' => 'Firebase FCM is disabled or not configured.',
            ];
        }

        $projectId = trim((string) ($setting->public_config['project_id'] ?? ''));
        $token = trim((string) $device->fcm_token);
        if ($token === '') {
            $this->deactivateInvalidDevice($device, 'Empty FCM token');

            return [
                'status' => 'device_token_invalid',
                'response' => null,
                'error' => 'Empty FCM device token.',
            ];
        }

        try {
            $accessToken = $this->fetchAccessToken($setting);
            $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            $stringData = [];
            foreach ($data as $k => $v) {
                $stringData[(string) $k] = (string) $v;
            }
            if ($imageUrl !== null && trim($imageUrl) !== '') {
                $stringData['image_url'] = trim($imageUrl);
            }

            $notificationPayload = [
                'title' => $title,
                'body' => $body,
            ];
            $androidNotification = [
                'channel_id' => $stringData['android_channel_id'] ?? 'mistri_bookings',
                'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
            ];
            if ($imageUrl !== null && trim($imageUrl) !== '') {
                $notificationPayload['image'] = trim($imageUrl);
                $androidNotification['image'] = trim($imageUrl);
            }

            $response = Http::timeout(10)
                ->withToken($accessToken)
                ->post($endpoint, [
                    'message' => [
                        'token' => $token,
                        'notification' => $notificationPayload,
                        'data' => $stringData,
                        'android' => [
                            'priority' => 'HIGH',
                            'notification' => $androidNotification,
                        ],
                    ],
                ]);

            if ($response->successful()) {
                $device->forceFill(['last_notified_at' => now()])->save();

                return [
                    'status' => 'accepted_by_fcm',
                    'response' => (string) $response->body(),
                    'error' => null,
                ];
            }

            $errorBody = (string) $response->body();
            $json = $response->json() ?? [];
            $errorCode = (string) ($json['error']['details'][0]['errorCode'] ?? ($json['error']['status'] ?? ''));

            if ($response->status() === 404 || in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true)) {
                $this->deactivateInvalidDevice($device, "FCM rejected token ({$errorCode})");

                return [
                    'status' => 'device_token_invalid',
                    'response' => $errorBody,
                    'error' => "Invalid or unregistered device token ({$errorCode}).",
                ];
            }

            return [
                'status' => 'failed',
                'response' => $errorBody,
                'error' => $this->sanitizeError("FCM HTTP {$response->status()}: {$errorCode}"),
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'failed',
                'response' => null,
                'error' => $this->sanitizeError($e->getMessage()),
            ];
        }
    }

    public function deactivateInvalidDevice(UserDevice $device, string $reason): void
    {
        $device->forceFill([
            'is_active' => false,
            'revoked_at' => now(),
            'revocation_reason' => mb_substr($reason, 0, 250),
        ])->save();
    }

    protected function fetchAccessToken(IntegrationSetting $setting): string
    {
        $credState = $setting->readCredentialsSafely();
        if ($credState['unreadable']) {
            throw new \RuntimeException('Firebase FCM stored credentials could not be decrypted and require reconfiguration.');
        }
        $creds = $credState['credentials'];
        $clientEmail = (string) ($creds['client_email'] ?? '');
        $privateKey = (string) ($creds['private_key'] ?? '');
        $tokenUri = (string) ($creds['token_uri'] ?? self::TOKEN_URL);

        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'iss' => $clientEmail,
            'scope' => self::FCM_SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signature = '';
        $signingInput = "{$header}.{$claims}";
        $keyResource = openssl_pkey_get_private($privateKey);
        if ($keyResource === false || ! openssl_sign($signingInput, $signature, $keyResource, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Unable to sign Firebase JWT assertion with stored private key.');
        }

        $jwt = "{$signingInput}.".$this->base64UrlEncode($signature);

        $response = Http::asForm()->timeout(10)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Firebase OAuth2 token exchange failed (HTTP '.$response->status().').');
        }

        $accessToken = (string) ($response->json('access_token') ?? '');
        if ($accessToken === '') {
            throw new \RuntimeException('Firebase OAuth2 response did not include an access_token.');
        }

        return $accessToken;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }
        $local = mb_substr($parts[0], 0, 3).'***';

        return "{$local}@{$parts[1]}";
    }

    private function sanitizeError(string $message): string
    {
        return mb_substr(preg_replace('/-----BEGIN .*?-----END [^-]+-----/s', '[REDACTED_KEY]', $message) ?? $message, 0, 500);
    }
}
