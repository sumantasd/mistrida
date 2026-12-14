<?php

namespace App\Contracts;

use App\Models\Payment;

interface PaymentGatewayInterface
{
    public function providerKey(): string;

    public function label(): string;

    /**
     * Validate required credentials for the target environment.
     *
     * @param  array<string, mixed>  $credentials
     * @return array<string, string> Field-keyed validation errors (empty if valid)
     */
    public function validateCredentials(array $credentials, string $environment): array;

    /**
     * Test connectivity / token or order endpoint without initiating a real payment.
     *
     * @param  array<string, mixed>  $credentials
     * @return array{ok: bool, status: string, message: string}
     */
    public function testConnection(array $credentials, string $environment): array;

    /**
     * Create a payment order / session with the provider.
     *
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $context
     * @return array{
     *   gateway_order_id: string,
     *   gateway_session_id: ?string,
     *   checkout_url: ?string,
     *   gateway_status: string,
     *   client_payload: array<string, mixed>
     * }
     */
    public function createOrder(Payment $payment, array $credentials, string $environment, array $context = []): array;

    /**
     * Fetch normalized payment status directly from the provider.
     *
     * @param  array<string, mixed>  $credentials
     * @return array{
     *   status: \App\Enums\PaymentStatus,
     *   gateway_payment_id: ?string,
     *   gateway_status: string
     * }
     */
    public function fetchPaymentStatus(Payment $payment, array $credentials, string $environment): array;

    /**
     * Verify webhook authenticity against raw HTTP body and headers.
     *
     * @param  array<string, string|array<int, string>|null>  $headers
     * @param  array<string, mixed>  $credentials
     */
    public function verifyWebhookSignature(string $rawBody, array $headers, array $credentials, string $environment): bool;

    /**
     * Parse and normalize a verified webhook payload.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string|array<int, string>|null>  $headers
     * @return array{
     *   event_id: string,
     *   event_type: string,
     *   gateway_order_id: ?string,
     *   gateway_payment_id: ?string,
     *   status: \App\Enums\PaymentStatus,
     *   gateway_status: string
     * }
     */
    public function parseWebhookPayload(array $payload, array $headers): array;

    /**
     * Verify a client callback/redirect payload securely (cryptographic check or S2S status fetch).
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $credentials
     * @return array{
     *   verified: bool,
     *   status: \App\Enums\PaymentStatus,
     *   gateway_payment_id: ?string,
     *   gateway_status: string
     * }
     */
    public function verifyCallback(Payment $payment, array $payload, array $credentials, string $environment): array;
}
