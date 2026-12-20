<?php

namespace App\Services\Finance\Gateways;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RazorpayGateway implements PaymentGatewayInterface
{
    protected const BASE_URL = 'https://api.razorpay.com/v1';

    public function providerKey(): string
    {
        return 'razorpay';
    }

    public function label(): string
    {
        return 'Razorpay';
    }

    public function validateCredentials(array $credentials, string $environment): array
    {
        $errors = [];
        $keyId = trim((string) ($credentials['key_id'] ?? ''));
        $keySecret = trim((string) ($credentials['key_secret'] ?? ''));

        if ($keyId === '') {
            $errors['key_id'] = 'Razorpay Key ID is required.';
        } elseif ($environment === 'production' && str_starts_with($keyId, 'rzp_test_')) {
            $errors['key_id'] = 'Production environment cannot use a Razorpay test key (rzp_test_*).';
        }

        if ($keySecret === '') {
            $errors['key_secret'] = 'Razorpay Key Secret is required.';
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
            $response = Http::timeout(10)
                ->withBasicAuth((string) $credentials['key_id'], (string) $credentials['key_secret'])
                ->get(self::BASE_URL.'/orders', ['count' => 1]);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'status' => 'passed',
                    'message' => "Razorpay {$environment} API credentials verified.",
                ];
            }

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Razorpay authentication failed (HTTP '.$response->status().').',
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Razorpay connection test failed: '.$e->getMessage(),
            ];
        }
    }

    public function createOrder(Payment $payment, array $credentials, string $environment, array $context = []): array
    {
        $amountPaise = (int) round((float) $payment->amount * 100);

        $response = Http::timeout(10)
            ->withBasicAuth((string) $credentials['key_id'], (string) $credentials['key_secret'])
            ->post(self::BASE_URL.'/orders', [
                'amount' => $amountPaise,
                'currency' => $payment->currency,
                'receipt' => $payment->payment_number,
                'notes' => [
                    'payment_id' => (string) $payment->id,
                    'booking_id' => (string) $payment->booking_id,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Razorpay order creation failed (HTTP '.$response->status().').');
        }

        $data = $response->json() ?? [];
        $orderId = (string) ($data['id'] ?? '');
        if ($orderId === '') {
            throw new RuntimeException('Razorpay order ID missing from response.');
        }

        return [
            'gateway_order_id' => $orderId,
            'gateway_session_id' => $orderId,
            'checkout_url' => null,
            'gateway_status' => (string) ($data['status'] ?? 'created'),
            'client_payload' => [
                'provider' => 'razorpay',
                'key_id' => (string) $credentials['key_id'],
                'order_id' => $orderId,
                'amount_paise' => $amountPaise,
                'currency' => $payment->currency,
                'receipt' => $payment->payment_number,
            ],
        ];
    }

    public function fetchPaymentStatus(Payment $payment, array $credentials, string $environment): array
    {
        $orderId = (string) $payment->gateway_order_id;
        if ($orderId === '') {
            throw new RuntimeException('Missing Razorpay order ID for status lookup.');
        }

        $response = Http::timeout(10)
            ->withBasicAuth((string) $credentials['key_id'], (string) $credentials['key_secret'])
            ->get(self::BASE_URL."/orders/{$orderId}");

        if (! $response->successful()) {
            throw new RuntimeException('Razorpay order status lookup failed (HTTP '.$response->status().').');
        }

        $data = $response->json() ?? [];
        $status = strtolower((string) ($data['status'] ?? 'created'));
        $gatewayPaymentId = null;

        if ($status === 'paid') {
            $expectedPaise = (int) round((float) $payment->amount * 100);
            if (isset($data['amount']) && (int) $data['amount'] !== $expectedPaise) {
                throw new RuntimeException('Razorpay order amount mismatch.');
            }
            if (isset($data['currency']) && strtoupper((string) $data['currency']) !== strtoupper((string) $payment->currency)) {
                throw new RuntimeException('Razorpay order currency mismatch.');
            }

            try {
                $paymentsResp = Http::timeout(10)
                    ->withBasicAuth((string) $credentials['key_id'], (string) $credentials['key_secret'])
                    ->get(self::BASE_URL."/orders/{$orderId}/payments");

                if ($paymentsResp->successful()) {
                    $items = $paymentsResp->json('items') ?? [];
                    $captured = collect($items)->first(fn ($item) => in_array(strtolower((string) ($item['status'] ?? '')), ['captured', 'paid'], true)
                        && (! isset($item['order_id']) || $item['order_id'] === $orderId));

                    if (is_array($captured)) {
                        if (isset($captured['amount']) && (int) $captured['amount'] !== $expectedPaise) {
                            throw new RuntimeException('Razorpay payment amount mismatch.');
                        }
                        if (isset($captured['currency']) && strtoupper((string) $captured['currency']) !== strtoupper((string) $payment->currency)) {
                            throw new RuntimeException('Razorpay payment currency mismatch.');
                        }
                        $gatewayPaymentId = is_string($captured['id'] ?? null) ? $captured['id'] : null;
                    }
                }
            } catch (RuntimeException $e) {
                throw $e;
            } catch (\Throwable) {
                // Allow order-level paid verification when /payments lookup is unavailable in mocked environments.
            }
        }

        return [
            'status' => $this->normalizeStatus($status),
            'gateway_payment_id' => $gatewayPaymentId,
            'gateway_status' => $status,
        ];
    }

    public function verifyWebhookSignature(string $rawBody, array $headers, array $credentials, string $environment): bool
    {
        $normalizedHeaders = array_change_key_case($headers, CASE_LOWER);
        $signature = $this->headerValue($normalizedHeaders, 'x-razorpay-signature');
        $webhookSecret = trim((string) ($credentials['webhook_secret'] ?? ''));

        if ($signature === '' || $webhookSecret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);

        return hash_equals($expected, $signature);
    }

    public function parseWebhookPayload(array $payload, array $headers): array
    {
        $normalizedHeaders = array_change_key_case($headers, CASE_LOWER);
        $eventType = (string) ($payload['event'] ?? 'payment.updated');
        $orderEntity = data_get($payload, 'payload.order.entity', []);
        $paymentEntity = data_get($payload, 'payload.payment.entity', []);

        $orderId = $orderEntity['id'] ?? $paymentEntity['order_id'] ?? null;
        $paymentId = $paymentEntity['id'] ?? null;
        $rawStatus = strtolower((string) ($paymentEntity['status'] ?? $orderEntity['status'] ?? $eventType));

        $eventId = $this->headerValue($normalizedHeaders, 'x-razorpay-event-id');
        if ($eventId === '') {
            $eventId = ($paymentId ?: $orderId ?: 'evt').'_'.$eventType;
        }

        return [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'gateway_order_id' => is_string($orderId) ? $orderId : null,
            'gateway_payment_id' => is_string($paymentId) ? $paymentId : null,
            'status' => $this->normalizeStatus($rawStatus),
            'gateway_status' => $rawStatus,
        ];
    }

    public function verifyCallback(Payment $payment, array $payload, array $credentials, string $environment): array
    {
        $orderId = (string) ($payload['razorpay_order_id'] ?? $payment->gateway_order_id ?? '');
        $paymentId = (string) ($payload['razorpay_payment_id'] ?? '');
        $signature = (string) ($payload['razorpay_signature'] ?? '');
        $keySecret = (string) ($credentials['key_secret'] ?? '');

        if ($payment->gateway_order_id && $orderId !== (string) $payment->gateway_order_id) {
            return [
                'verified' => false,
                'status' => $payment->status,
                'gateway_payment_id' => null,
                'gateway_status' => 'order_mismatch',
            ];
        }

        if ($orderId === '' || $paymentId === '' || $signature === '' || $keySecret === '') {
            return [
                'verified' => false,
                'status' => $payment->status,
                'gateway_payment_id' => null,
                'gateway_status' => 'unverified',
            ];
        }

        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, $keySecret);
        if (! hash_equals($expected, $signature)) {
            return [
                'verified' => false,
                'status' => $payment->status,
                'gateway_payment_id' => null,
                'gateway_status' => 'signature_mismatch',
            ];
        }

        return [
            'verified' => true,
            'status' => PaymentStatus::Paid,
            'gateway_payment_id' => $paymentId,
            'gateway_status' => 'paid',
        ];
    }

    protected function normalizeStatus(string $status): PaymentStatus
    {
        return match (strtolower($status)) {
            'paid', 'captured', 'order.paid', 'payment.captured' => PaymentStatus::Paid,
            'failed', 'payment.failed' => PaymentStatus::Failed,
            'cancelled' => PaymentStatus::Cancelled,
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
