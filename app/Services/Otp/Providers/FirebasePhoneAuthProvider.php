<?php

namespace App\Services\Otp\Providers;

use App\Models\IntegrationSetting;
use App\Support\PhoneNumber;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class FirebasePhoneAuthProvider
{
    private const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    /**
     * Verify a Firebase ID token server-side and return normalized phone + claims.
     *
     * @return array{uid: string, phone: string, claims: array<string, mixed>}
     */
    public function verifyIdToken(string $idToken): array
    {
        $setting = IntegrationSetting::query()
            ->where('category', 'auth')
            ->where('provider_key', 'firebase_otp')
            ->first();

        $public = is_array($setting?->public_config) ? $setting->public_config : [];
        $projectId = trim((string) ($public['project_id'] ?? ''));
        $timeout = max(3, min(30, (int) ($public['timeout_seconds'] ?? 10)));

        if ($projectId === '') {
            throw new AuthenticationException('Firebase Phone Authentication is not configured.');
        }

        $parts = explode('.', trim($idToken));
        if (count($parts) !== 3) {
            throw new AuthenticationException('Invalid Firebase ID token format.');
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $header = json_decode($this->base64UrlDecode($headerB64), true);
        $claims = json_decode($this->base64UrlDecode($payloadB64), true);
        $signature = $this->base64UrlDecode($signatureB64);

        if (! is_array($header) || ! is_array($claims) || $signature === '') {
            throw new AuthenticationException('Malformed Firebase ID token.');
        }

        if (($header['alg'] ?? null) !== 'RS256' || empty($header['kid']) || ! is_string($header['kid'])) {
            throw new AuthenticationException('Unsupported Firebase token signature algorithm.');
        }

        $certs = $this->fetchPublicCertificates($timeout);
        $pem = $certs[$header['kid']] ?? null;

        if ((! is_string($pem) || $pem === '') && ! Cache::has('auth:firebase_jwks_refresh_cooldown')) {
            Cache::put('auth:firebase_jwks_refresh_cooldown', true, now()->addSeconds(60));
            Cache::forget('auth:firebase_jwks_certs');
            $certs = $this->fetchPublicCertificates($timeout);
            $pem = $certs[$header['kid']] ?? null;
        }

        if (! is_string($pem) || $pem === '') {
            throw new AuthenticationException('Unable to match Firebase token signing key.');
        }

        $publicKey = openssl_pkey_get_public($pem);
        if ($publicKey === false) {
            throw new AuthenticationException('Invalid Firebase public certificate.');
        }

        $verified = openssl_verify("{$headerB64}.{$payloadB64}", $signature, $publicKey, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            throw new AuthenticationException('Firebase ID token signature verification failed.');
        }

        $now = time();
        $exp = (int) ($claims['exp'] ?? 0);
        $iat = (int) ($claims['iat'] ?? 0);
        $aud = (string) ($claims['aud'] ?? '');
        $iss = (string) ($claims['iss'] ?? '');
        $sub = trim((string) ($claims['sub'] ?? ''));

        if ($exp <= $now || $iat > ($now + 60)) {
            throw new AuthenticationException('Firebase ID token has expired.');
        }

        if ($aud !== $projectId || $iss !== "https://securetoken.google.com/{$projectId}" || $sub === '') {
            throw new AuthenticationException('Firebase ID token project or issuer mismatch.');
        }

        $rawPhone = (string) ($claims['phone_number'] ?? '');
        $normalizedPhone = PhoneNumber::normalize($rawPhone);

        if (! $normalizedPhone || ! preg_match('/^\+[1-9]\d{7,14}$/', $normalizedPhone)) {
            throw new AuthenticationException('Firebase ID token does not contain a verified phone number.');
        }

        return [
            'uid' => $sub,
            'phone' => $normalizedPhone,
            'claims' => $claims,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function fetchPublicCertificates(int $timeout): array
    {
        $cached = Cache::get('auth:firebase_jwks_certs');
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $response = Http::timeout($timeout)->acceptJson()->get(self::CERTS_URL);

        if (! $response->successful()) {
            throw new AuthenticationException('Unable to fetch Firebase verification certificates.');
        }

        $data = $response->json();
        if (! is_array($data) || $data === []) {
            return [];
        }

        Cache::put('auth:firebase_jwks_certs', $data, now()->addMinutes(55));

        return $data;
    }

    protected function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder > 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($input, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}
