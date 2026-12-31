<?php

namespace App\Services\Finance\Gateways;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PhonePeGateway implements PaymentGatewayInterface
{
    public function providerKey(): string
    {
        return 'phonepe';
    }

    public function label(): string
    {
        return 'PhonePe';
    }

    protected function baseUrl(string $environment): string
    {
        return $environment === 'production'
            ? 'https://api.phonepe.com/apis/pg'
            : 'https://api-preprod.phonepe.com/apis/pg-sandbox';
    }

    protected function authTokenUrl(string $environment): string
    {
        return $environment === 'production'
            ? 'https://api.phonepe.com/apis/identity-manager/v1/oauth/token'
            : 'https://api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token';
    }

    public function validateCredentials(array $credentials, string $environment): array
    {
        $errors = [];
        if (trim((string) ($credentials['merchant_id'] ?? '')) === '') {
            $errors['merchant_id'] = 'PhonePe Merchant ID is required.';
        }
        if (trim((string) ($credentials['client_id'] ?? '')) === '') {
            $errors['client_id'] = 'PhonePe Client ID is required.';
        }
        if (trim((string) ($credentials['client_secret'] ?? '')) === '') {
            $errors['client_secret'] = 'PhonePe Client Secret is required.';
        }
        if (trim((string) ($credentials['client_version'] ?? '')) === '') {
            $errors['client_version'] = 'PhonePe Client Version is required (e.g. 1).';
        }

        return $errors;
    }

    public function testConnection(array $credentials, string $environment): array
    {
        $errors = $this->validateCredentials($credentials, $environment);
        if ($errors !== []) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => reset($errors),
            ];
        }

        try {
            $token = $this->fetchOAuthToken($credentials, $environment);

            return [
                'ok' => $token !== '',
                'status' => $token !== '' ? 'passed' : 'failed',
                'message' => $token !== ''
                    ? "PhonePe {$environment} OAuth token verified."
                    : 'PhonePe OAuth token response was empty.',
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'PhonePe connection test failed: '.$e->getMessage(),
            ];
        }
    }

    public function createOrder(Payment $payment, array $credentials, string $environment, array $context = []): array
    {
        $token = $this->fetchOAuthToken($credentials, $environment);
        $merchantOrderId = $payment->payment_number;
        $amountPaise = (int) round((float) $payment->amount * 100);
        $redirectUrl = (string) ($context['return_url'] ?? config('app.url').'/payments/callback');

        $response = Http::timeout(10)
            ->withHeaders([
                'Authorization' => 'O-Bearer '.$token,
                'Content-Type' => 'application/json',
            ])
            ->post($this->baseUrl($environment).'/checkout/v2/pay', [
                'merchantOrderId' => $merchantOrderId,
                'amount' => $amountPaise,
                'expireAfter' => 1200,
                'paymentFlow' => [
                    'type' => 'PG_CHECKOUT',
                    'merchantUrls' => [
                        'redirectUrl' => $redirectUrl,
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PhonePe order creation failed (HTTP '.$response->status().').');
        }

        $data = $response->json() ?? [];
        $orderId = (string) ($data['orderId'] ?? $merchantOrderId);
        $redirectCheckoutUrl = $data['redirectUrl'] ?? null;

        return [
            'gateway_order_id' => $merchantOrderId,
            'gateway_session_id' => $orderId,
            'checkout_url' => is_string($redirectCheckoutUrl) ? $redirectCheckoutUrl : null,
            'gateway_status' => (string) ($data['state'] ?? 'PENDING'),
            'client_payload' => [
                'provider' => 'phonepe',
                'merchant_order_id' => $merchantOrderId,
                'order_id' => $orderId,
                'redirect_url' => $redirectCheckoutUrl,
                'amount_paise' => $amountPaise,
                'currency' => $payment->currency,
            ],
        ];
    }

    public function fetchPaymentStatus(Payment $payment, array $credentials, string $environment): array
    {
        $token = $this->fetchOAuthToken($credentials, $environment);
        $merchantOrderId = $payment->gateway_order_id ?: $payment->payment_number;

        $response = Http::timeout(10)
            ->withHeaders([
                'Authorization' => 'O-Bearer '.$token,
            ])
            ->get($this->baseUrl($environment)."/checkout/v2/order/{$merchantOrderId}/status", [
                'details' => 'false',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PhonePe status lookup failed (HTTP '.$response->status().').');
        }

        $data = $response->json() ?? [];
        if (isset($data['merchantOrderId']) && (string) $data['merchantOrderId'] !== $merchantOrderId) {
            throw new RuntimeException('PhonePe merchant order ID mismatch.');
        }

        $state = strtoupper((string) ($data['state'] ?? 'PENDING'));
        $normalized = $this->normalizeState($state);
        $txnId = data_get($data, 'paymentDetails.0.transactionId') ?? data_get($data, 'orderId');

        if ($normalized === PaymentStatus::Paid) {
            $expectedPaise = (int) round((float) $payment->amount * 100);
            $actualAmount = $data['amount'] ?? data_get($data, 'paymentDetails.0.amount');
            if ($actualAmount === null || (int) $actualAmount !== $expectedPaise) {
                throw new RuntimeException('PhonePe payment amount mismatch.');
            }

            $actualCurrency = $data['currency'] ?? data_get($data, 'paymentDetails.0.currency');
            if ($actualCurrency !== null && strtoupper((string) $actualCurrency) !== strtoupper((string) $payment->currency)) {
                throw new RuntimeException('PhonePe payment currency mismatch.');
            }

            if (! is_string($txnId) || trim($txnId) === '') {
                throw new RuntimeException('PhonePe transaction ID missing.');
            }
        }

        return [
            'status' => $normalized,
            'gateway_payment_id' => is_string($txnId) ? $txnId : null,
            'gateway_status' => $state,
        ];
    }

    public function verifyWebhookSignature(string $rawBody, array $headers, array $credentials, string $environment): bool
    {
        $normalizedHeaders = array_change_key_case($headers, CASE_LOWER);

        // Option A: PhonePe v2 HMAC checksum signature header
        $checksumSignature = $this->headerValue($normalizedHeaders, 'x-phonepe-checksum-signature');
        $hmacSecret = trim((string) ($credentials['webhook_secret'] ?? ''));
        if ($checksumSignature !== '' && $hmacSecret !== '') {
            $expected = hash_hmac('sha256', $rawBody, $hmacSecret);

            return hash_equals($expected, $checksumSignature);
        }

        // Option B: PhonePe v2 SHA256(username:password) Authorization header
        $authHeader = $this->headerValue($normalizedHeaders, 'authorization');
        $username = trim((string) ($credentials['webhook_username'] ?? ''));
        $password = trim((string) ($credentials['webhook_password'] ?? ''));

        if ($authHeader !== '' && $username !== '' && $password !== '') {
            $expectedHash = hash('sha256', $username.':'.$password);
            $provided = preg_replace('/^SHA256\s+/i', '', trim($authHeader)) ?? '';

            return hash_equals($expectedHash, strtolower($provided));
        }

        return false;
    }

    public function parseWebhookPayload(array $payload, array $headers): array
    {
        $eventType = (string) ($payload['event'] ?? 'checkout.order.status');
        $data = is_array($payload['payload'] ?? null) ? $payload['payload'] : $payload;

        $state = strtoupper((string) ($data['state'] ?? match ($eventType) {
            'checkout.order.completed' => 'COMPLETED',
            'checkout.order.failed' => 'FAILED',
            default => 'PENDING',
        }));

        $merchantOrderId = $data['merchantOrderId'] ?? null;
        $txnId = data_get($data, 'paymentDetails.0.transactionId') ?? $data['orderId'] ?? null;
        $eventId = (string) ($payload['eventId'] ?? $data['orderId'] ?? hash('sha256', json_encode($payload) ?: ''));

        return [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'gateway_order_id' => is_string($merchantOrderId) ? $merchantOrderId : null,
            'gateway_payment_id' => is_string($txnId) ? $txnId : null,
            'status' => $this->normalizeState($state),
            'gateway_status' => $state,
        ];
    }

    public function verifyCallback(Payment $payment, array $payload, array $credentials, string $environment): array
    {
        $expectedOrderId = $payment->gateway_order_id ?: $payment->payment_number;
        $providedOrderId = (string) ($payload['merchantOrderId'] ?? $payload['order_id'] ?? '');
        if ($providedOrderId !== '' && $providedOrderId !== $expectedOrderId) {
            return [
                'verified' => false,
                'status' => $payment->status,
                'gateway_payment_id' => null,
                'gateway_status' => 'order_mismatch',
            ];
        }

        $result = $this->fetchPaymentStatus($payment, $credentials, $environment);

        $providedTxnId = (string) ($payload['transactionId'] ?? $payload['gateway_payment_id'] ?? '');
        if ($providedTxnId !== '' && $result['gateway_payment_id'] && $providedTxnId !== $result['gateway_payment_id']) {
            return [
                'verified' => false,
                'status' => $payment->status,
                'gateway_payment_id' => null,
                'gateway_status' => 'transaction_mismatch',
            ];
        }

        return [
            'verified' => true,
            'status' => $result['status'],
            'gateway_payment_id' => $result['gateway_payment_id'],
            'gateway_status' => $result['gateway_status'],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    protected function fetchOAuthToken(array $credentials, string $environment): string
    {
        $response = Http::timeout(10)
            ->asForm()
            ->post($this->authTokenUrl($environment), [
                'client_id' => (string) ($credentials['client_id'] ?? ''),
                'client_version' => (string) ($credentials['client_version'] ?? '1'),
                'client_secret' => (string) ($credentials['client_secret'] ?? ''),
                'grant_type' => 'client_credentials',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PhonePe OAuth authentication failed (HTTP '.$response->status().').');
        }

        $token = (string) ($response->json('access_token') ?? '');
        if ($token === '') {
            throw new RuntimeException('PhonePe OAuth token missing from response.');
        }

        return $token;
    }

    protected function normalizeState(string $state): PaymentStatus
    {
        return match (strtoupper($state)) {
            'COMPLETED', 'SUCCESS' => PaymentStatus::Paid,
            'FAILED', 'DECLINED', 'EXPIRED' => PaymentStatus::Failed,
            'CANCELLED' => PaymentStatus::Cancelled,
            default => PaymentStatus::Initiated,
        };
    }

    /**
     * @param  array<string, string|array<int, string>|null>  $headers
     */
    protected function headerValue(array $headers, string $key): string
    {
        $value = $headers[$key] ?? '';

        return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
    }
}
