<?php

namespace App\Services\Finance\Gateways;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CashfreeGateway implements PaymentGatewayInterface
{
    protected const API_VERSION = '2023-08-01';

    public function providerKey(): string
    {
        return 'cashfree';
    }

    public function label(): string
    {
        return 'Cashfree';
    }

    protected function baseUrl(string $environment): string
    {
        return $environment === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    public function validateCredentials(array $credentials, string $environment): array
    {
        $errors = [];
        if (trim((string) ($credentials['client_id'] ?? '')) === '') {
            $errors['client_id'] = 'Cashfree App ID / Client ID is required.';
        }
        if (trim((string) ($credentials['client_secret'] ?? '')) === '') {
            $errors['client_secret'] = 'Cashfree Client Secret is required.';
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
            // Query a non-existent order probe: 200 or 404 confirms valid auth; 401/403 indicates invalid credentials.
            $response = Http::timeout(10)
                ->withHeaders($this->headers($credentials))
                ->get($this->baseUrl($environment).'/orders/mistri_probe_0');

            if ($response->status() === 401 || $response->status() === 403) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => 'Cashfree authentication rejected (HTTP '.$response->status().').',
                ];
            }

            if ($response->successful() || $response->status() === 404) {
                return [
                    'ok' => true,
                    'status' => 'passed',
                    'message' => "Cashfree {$environment} credentials verified.",
                ];
            }

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Cashfree connection probe returned HTTP '.$response->status().'.',
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Cashfree connection test failed: '.$e->getMessage(),
            ];
        }
    }

    public function createOrder(Payment $payment, array $credentials, string $environment, array $context = []): array
    {
        $customer = $payment->customer;
        $orderId = $payment->payment_number;
        $returnUrl = (string) ($context['return_url'] ?? config('app.url').'/payments/callback');
        $notifyUrl = (string) ($context['notify_url'] ?? config('app.url').'/api/v1/webhooks/cashfree');

        $response = Http::timeout(10)
            ->withHeaders($this->headers($credentials))
            ->post($this->baseUrl($environment).'/orders', [
                'order_id' => $orderId,
                'order_amount' => round((float) $payment->amount, 2),
                'order_currency' => $payment->currency,
                'customer_details' => [
                    'customer_id' => 'cust_'.$payment->customer_id,
                    'customer_name' => $customer?->name ?? 'Mistri Da Customer',
                    'customer_email' => $customer?->email ?? 'customer@mistrida.local',
                    'customer_phone' => preg_replace('/\D+/', '', (string) ($customer?->phone ?? '9999999999')) ?: '9999999999',
                ],
                'order_meta' => [
                    'return_url' => $returnUrl,
                    'notify_url' => $notifyUrl,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Cashfree order creation failed (HTTP '.$response->status().').');
        }

        $data = $response->json() ?? [];
        $sessionId = $data['payment_session_id'] ?? null;

        return [
            'gateway_order_id' => (string) ($data['order_id'] ?? $orderId),
            'gateway_session_id' => is_string($sessionId) ? $sessionId : null,
            'checkout_url' => null,
            'gateway_status' => (string) ($data['order_status'] ?? 'ACTIVE'),
            'client_payload' => [
                'provider' => 'cashfree',
                'order_id' => (string) ($data['order_id'] ?? $orderId),
                'cf_order_id' => $data['cf_order_id'] ?? null,
                'payment_session_id' => $sessionId,
                'environment' => $environment,
                'amount' => round((float) $payment->amount, 2),
                'currency' => $payment->currency,
            ],
        ];
    }

    public function fetchPaymentStatus(Payment $payment, array $credentials, string $environment): array
    {
        $orderId = $payment->gateway_order_id ?: $payment->payment_number;

        $response = Http::timeout(10)
            ->withHeaders($this->headers($credentials))
            ->get($this->baseUrl($environment)."/orders/{$orderId}");

        if (! $response->successful()) {
            throw new RuntimeException('Cashfree order status lookup failed (HTTP '.$response->status().').');
        }

        $data = $response->json() ?? [];
        if (isset($data['order_id']) && (string) $data['order_id'] !== $orderId) {
            throw new RuntimeException('Cashfree order ID mismatch.');
        }

        $orderStatus = strtoupper((string) ($data['order_status'] ?? 'ACTIVE'));
        $normalized = $this->normalizeOrderStatus($orderStatus);
        $cfOrderId = isset($data['cf_order_id']) ? trim((string) $data['cf_order_id']) : null;

        if ($normalized === PaymentStatus::Paid) {
            $expectedPaise = (int) round((float) $payment->amount * 100);
            if (! isset($data['order_amount']) || (int) round((float) $data['order_amount'] * 100) !== $expectedPaise) {
                throw new RuntimeException('Cashfree order amount mismatch.');
            }

            if (! isset($data['order_currency']) || strtoupper((string) $data['order_currency']) !== strtoupper((string) $payment->currency)) {
                throw new RuntimeException('Cashfree order currency mismatch.');
            }

            if ($cfOrderId === null || $cfOrderId === '') {
                throw new RuntimeException('Cashfree order reference missing.');
            }
        }

        return [
            'status' => $normalized,
            'gateway_payment_id' => ($cfOrderId !== null && $cfOrderId !== '') ? $cfOrderId : null,
            'gateway_status' => $orderStatus,
        ];
    }

    public function verifyWebhookSignature(string $rawBody, array $headers, array $credentials, string $environment): bool
    {
        $normalizedHeaders = array_change_key_case($headers, CASE_LOWER);
        $signature = $this->headerValue($normalizedHeaders, 'x-webhook-signature');
        $timestamp = $this->headerValue($normalizedHeaders, 'x-webhook-timestamp');
        $secret = trim((string) (($credentials['webhook_secret'] ?? '') ?: ($credentials['client_secret'] ?? '')));

        if ($signature === '' || $timestamp === '' || $secret === '') {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $timestamp.$rawBody, $secret, true));

        return hash_equals($expected, $signature);
    }

    public function parseWebhookPayload(array $payload, array $headers): array
    {
        $eventType = (string) ($payload['type'] ?? 'PAYMENT_WEBHOOK');
        $orderId = data_get($payload, 'data.order.order_id');
        $paymentId = data_get($payload, 'data.payment.cf_payment_id');
        $paymentStatus = strtoupper((string) (data_get($payload, 'data.payment.payment_status') ?? data_get($payload, 'data.order.order_status') ?? 'PENDING'));
        $eventId = (string) ($payload['event_time'] ?? data_get($payload, 'data.payment.cf_payment_id') ?? hash('sha256', json_encode($payload) ?: ''));

        return [
            'event_id' => $eventId.'_'.$eventType,
            'event_type' => $eventType,
            'gateway_order_id' => is_string($orderId) ? $orderId : null,
            'gateway_payment_id' => $paymentId !== null ? (string) $paymentId : null,
            'status' => $this->normalizeOrderStatus($paymentStatus),
            'gateway_status' => $paymentStatus,
        ];
    }

    public function verifyCallback(Payment $payment, array $payload, array $credentials, string $environment): array
    {
        $expectedOrderId = $payment->gateway_order_id ?: $payment->payment_number;
        $providedOrderId = (string) ($payload['order_id'] ?? '');
        if ($providedOrderId !== '' && $providedOrderId !== $expectedOrderId) {
            return [
                'verified' => false,
                'status' => $payment->status,
                'gateway_payment_id' => null,
                'gateway_status' => 'order_mismatch',
            ];
        }

        $result = $this->fetchPaymentStatus($payment, $credentials, $environment);

        return [
            'verified' => true,
            'status' => $result['status'],
            'gateway_payment_id' => $result['gateway_payment_id'],
            'gateway_status' => $result['gateway_status'],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, string>
     */
    protected function headers(array $credentials): array
    {
        return [
            'x-api-version' => (string) ($credentials['api_version'] ?? self::API_VERSION),
            'x-client-id' => (string) ($credentials['client_id'] ?? ''),
            'x-client-secret' => (string) ($credentials['client_secret'] ?? ''),
            'Content-Type' => 'application/json',
        ];
    }

    protected function normalizeOrderStatus(string $status): PaymentStatus
    {
        return match (strtoupper($status)) {
            'PAID', 'SUCCESS' => PaymentStatus::Paid,
            'FAILED', 'EXPIRED', 'TERMINATED', 'USER_DROPPED' => PaymentStatus::Failed,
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
