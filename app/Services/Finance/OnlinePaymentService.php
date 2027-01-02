<?php

namespace App\Services\Finance;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\CustomerSubscription;
use App\Models\MistriEarning;
use App\Models\PartnerSubscription;
use App\Models\NotificationDeliveryLog;
use App\Models\PartnerWalletRecharge;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\PaymentWebhookLog;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use App\Services\Admin\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OnlinePaymentService
{
    public function __construct(
        protected GatewayConfigService $gatewayConfigService,
        protected FinanceService $financeService,
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * Initiate an online payment for a customer booking using the active gateway,
     * or resume an existing initiated payment using its original provider.
     *
     * @param  array<string, mixed>  $context
     * @return array{payment: Payment, checkout: array<string, mixed>}
     */
    public function initiateBookingPayment(Booking $booking, User $customer, array $context = []): array
    {
        if ((int) $booking->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'booking_id' => 'You are not authorized to pay for this booking.',
            ]);
        }

        if (in_array($booking->status, [BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Expired], true)) {
            throw ValidationException::withMessages([
                'booking_id' => 'Cannot initiate payment for a cancelled, rejected, or expired booking.',
            ]);
        }

        if (! $this->gatewayConfigService->isCustomerBookingOnlineEnabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Customer online booking payments are currently disabled. Please use Cash / UPI on Service.',
            ]);
        }

        $activeGateway = $this->gatewayConfigService->resolveActiveGateway();

        return DB::transaction(function () use ($booking, $customer, $context, $activeGateway): array {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $alreadyPaid = Payment::query()
                ->where('booking_id', $lockedBooking->id)
                ->whereIn('status', [
                    PaymentStatus::Paid->value,
                    PaymentStatus::PartiallyRefunded->value,
                    PaymentStatus::Refunded->value,
                ])
                ->exists();

            if ($alreadyPaid) {
                throw ValidationException::withMessages([
                    'booking_id' => 'A successful payment already exists for this booking.',
                ]);
            }

            $existing = Payment::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('payment_method', PaymentMethod::OnlineGateway->value)
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Initiated->value])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                // Retain original provider for existing pending/initiated payments.
                $resolved = $this->gatewayConfigService->resolveProviderForPayment($existing);

                if ($existing->gateway_order_id) {
                    return [
                        'payment' => $existing->load(['booking', 'transactions']),
                        'checkout' => $this->buildResumedCheckoutPayload($existing, $resolved),
                    ];
                }
            } else {
                $resolved = $activeGateway;
                $amount = round((float) $lockedBooking->estimated_total_snapshot, 2);
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Booking estimated total must be greater than zero.',
                    ]);
                }

                $settings = $this->financeService->getFinanceSettings();
                $existing = Payment::query()->create([
                    'payment_number' => $this->generateUniqueNumber('PAY', Payment::class, 'payment_number'),
                    'booking_id' => $lockedBooking->id,
                    'customer_id' => $lockedBooking->customer_id,
                    'mistri_id' => $lockedBooking->mistri_id,
                    'payment_method' => PaymentMethod::OnlineGateway,
                    'status' => PaymentStatus::Initiated,
                    'amount' => $amount,
                    'refunded_amount' => 0,
                    'currency' => $settings['currency'],
                    'gateway_key' => $resolved['provider_key'],
                    'gateway_environment' => $resolved['environment'],
                ]);
            }

            $order = $resolved['adapter']->createOrder(
                $existing,
                $resolved['credentials'],
                $resolved['environment'],
                $context
            );

            $existing->update([
                'status' => PaymentStatus::Initiated,
                'gateway_order_id' => $order['gateway_order_id'],
                'gateway_session_id' => $order['gateway_session_id'],
                'gateway_status' => $order['gateway_status'],
                'checkout_url' => $order['checkout_url'],
            ]);

            $this->recordTransaction(
                payment: $existing,
                actor: $customer,
                type: 'initiation',
                status: PaymentStatus::Initiated->value,
                amount: (float) $existing->amount,
                reference: $order['gateway_order_id'],
                remarks: "Initiated via {$resolved['adapter']->label()} ({$resolved['environment']})"
            );

            $this->activityLogger->log(
                action: 'payment.initiated',
                summary: "Initiated {$resolved['adapter']->label()} payment {$existing->payment_number}",
                actor: $customer,
                subject: $existing,
                newValues: ['provider_code' => $resolved['provider_key'], 'status' => PaymentStatus::Initiated->value]
            );

            return [
                'payment' => $existing->fresh(['booking', 'transactions']),
                'checkout' => $order['client_payload'],
            ];
        });
    }

    /**
     * Initiate an online payment for a customer subscription using the active gateway.
     *
     * @param  array<string, mixed>  $context
     * @return array{payment: Payment, checkout: array<string, mixed>}
     */
    public function initiateSubscriptionPayment(CustomerSubscription $subscription, User $customer, array $context = []): array
    {
        if ((int) $subscription->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'subscription_id' => 'You are not authorized to pay for this subscription.',
            ]);
        }

        if ($subscription->status !== 'pending') {
            throw ValidationException::withMessages([
                'subscription_id' => 'Only pending subscriptions can be paid online.',
            ]);
        }

        if (! $this->gatewayConfigService->isSubscriptionOnlineEnabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online subscription payments are currently disabled by Admin.',
            ]);
        }

        $activeGateway = $this->gatewayConfigService->resolveActiveGateway();

        return DB::transaction(function () use ($subscription, $customer, $context, $activeGateway): array {
            $lockedSub = CustomerSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            $alreadyPaid = Payment::query()
                ->where('customer_subscription_id', $lockedSub->id)
                ->whereIn('status', [
                    PaymentStatus::Paid->value,
                    PaymentStatus::PartiallyRefunded->value,
                    PaymentStatus::Refunded->value,
                ])
                ->exists();

            if ($alreadyPaid) {
                throw ValidationException::withMessages([
                    'subscription_id' => 'A successful payment already exists for this subscription.',
                ]);
            }

            $resolved = $activeGateway;
            $amount = round((float) $lockedSub->price_snapshot, 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Subscription amount must be greater than zero.',
                ]);
            }

            $settings = $this->financeService->getFinanceSettings();
            $payment = Payment::query()->create([
                'payment_number' => $this->generateUniqueNumber('SUBPAY', Payment::class, 'payment_number'),
                'payment_purpose' => 'subscription',
                'booking_id' => null,
                'customer_subscription_id' => $lockedSub->id,
                'customer_id' => $lockedSub->customer_id,
                'mistri_id' => null,
                'payment_method' => PaymentMethod::OnlineGateway,
                'status' => PaymentStatus::Initiated,
                'amount' => $amount,
                'refunded_amount' => 0,
                'currency' => $settings['currency'],
                'gateway_key' => $resolved['provider_key'],
                'gateway_environment' => $resolved['environment'],
            ]);

            $order = $resolved['adapter']->createOrder(
                $payment,
                $resolved['credentials'],
                $resolved['environment'],
                $context
            );

            $payment->update([
                'status' => PaymentStatus::Initiated,
                'gateway_order_id' => $order['gateway_order_id'],
                'gateway_session_id' => $order['gateway_session_id'],
                'gateway_status' => $order['gateway_status'],
                'checkout_url' => $order['checkout_url'],
            ]);

            $this->recordTransaction(
                payment: $payment,
                actor: $customer,
                type: 'initiation',
                status: PaymentStatus::Initiated->value,
                amount: (float) $payment->amount,
                reference: $order['gateway_order_id'],
                remarks: "Subscription payment initiated via {$resolved['adapter']->label()} ({$resolved['environment']})"
            );

            $this->activityLogger->log(
                action: 'subscription_payment.initiated',
                summary: "Initiated {$resolved['adapter']->label()} subscription payment {$payment->payment_number}",
                actor: $customer,
                subject: $payment,
                newValues: ['provider_code' => $resolved['provider_key'], 'status' => PaymentStatus::Initiated->value]
            );

            return [
                'payment' => $payment->fresh(['customerSubscription', 'transactions']),
                'checkout' => $order['client_payload'],
            ];
        });
    }

    /**
     * Initiate an online payment for a partner subscription using the active gateway.
     *
     * @param  array<string, mixed>  $context
     * @return array{payment: Payment, checkout: array<string, mixed>}
     */
    public function initiatePartnerSubscriptionPayment(PartnerSubscription $subscription, User $partner, array $context = []): array
    {
        if ((int) $subscription->partner_id !== (int) $partner->id) {
            throw ValidationException::withMessages([
                'subscription_id' => 'You are not authorized to pay for this partner subscription.',
            ]);
        }

        if ($subscription->status !== 'pending') {
            throw ValidationException::withMessages([
                'subscription_id' => 'Only pending partner subscriptions can be paid online.',
            ]);
        }

        if (! $this->gatewayConfigService->isSubscriptionOnlineEnabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online subscription payments are currently disabled by Admin.',
            ]);
        }

        $activeGateway = $this->gatewayConfigService->resolveActiveGateway();

        return DB::transaction(function () use ($subscription, $partner, $context, $activeGateway): array {
            $lockedSub = PartnerSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            $alreadyPaid = Payment::query()
                ->where('partner_subscription_id', $lockedSub->id)
                ->whereIn('status', [
                    PaymentStatus::Paid->value,
                    PaymentStatus::PartiallyRefunded->value,
                    PaymentStatus::Refunded->value,
                ])
                ->exists();

            if ($alreadyPaid) {
                throw ValidationException::withMessages([
                    'subscription_id' => 'A successful payment already exists for this partner subscription.',
                ]);
            }

            $resolved = $activeGateway;
            $amount = round((float) $lockedSub->price_snapshot, 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Subscription amount must be greater than zero.',
                ]);
            }

            $settings = $this->financeService->getFinanceSettings();
            $payment = Payment::query()->create([
                'payment_number' => $this->generateUniqueNumber('PSUBPAY', Payment::class, 'payment_number'),
                'payment_purpose' => 'subscription',
                'booking_id' => null,
                'customer_subscription_id' => null,
                'partner_subscription_id' => $lockedSub->id,
                'customer_id' => $lockedSub->partner_id,
                'mistri_id' => $lockedSub->partner_id,
                'payment_method' => PaymentMethod::OnlineGateway,
                'status' => PaymentStatus::Initiated,
                'amount' => $amount,
                'refunded_amount' => 0,
                'currency' => $settings['currency'],
                'gateway_key' => $resolved['provider_key'],
                'gateway_environment' => $resolved['environment'],
            ]);

            $order = $resolved['adapter']->createOrder(
                $payment,
                $resolved['credentials'],
                $resolved['environment'],
                $context
            );

            $payment->update([
                'status' => PaymentStatus::Initiated,
                'gateway_order_id' => $order['gateway_order_id'],
                'gateway_session_id' => $order['gateway_session_id'],
                'gateway_status' => $order['gateway_status'],
                'checkout_url' => $order['checkout_url'],
            ]);

            $this->recordTransaction(
                payment: $payment,
                actor: $partner,
                type: 'initiation',
                status: PaymentStatus::Initiated->value,
                amount: (float) $payment->amount,
                reference: $order['gateway_order_id'],
                remarks: "Partner subscription payment initiated via {$resolved['adapter']->label()} ({$resolved['environment']})"
            );

            $this->activityLogger->log(
                action: 'partner_subscription_payment.initiated',
                summary: "Initiated {$resolved['adapter']->label()} partner subscription payment {$payment->payment_number}",
                actor: $partner,
                subject: $payment,
                newValues: ['provider_code' => $resolved['provider_key'], 'status' => PaymentStatus::Initiated->value]
            );

            return [
                'payment' => $payment->fresh(['partnerSubscription', 'transactions']),
                'checkout' => $order['client_payload'],
            ];
        });
    }

    /**
     * Initiate an online wallet recharge for an authenticated Partner using the active gateway.
     *
     * @param  array<string, mixed>  $context
     * @return array{recharge: PartnerWalletRecharge, payment: Payment, checkout: array<string, mixed>}
     */
    public function initiateWalletRecharge(User $partner, float $amount, array $context = []): array
    {
        if (! $partner->hasRole('mistri')) {
            throw ValidationException::withMessages([
                'partner_id' => 'Only Partner accounts can initiate wallet recharges.',
            ]);
        }

        $roundedAmount = round($amount, 2);
        if ($roundedAmount < 100 || $roundedAmount > 50000) {
            throw ValidationException::withMessages([
                'amount' => 'Recharge amount must be between ₹100.00 and ₹50,000.00.',
            ]);
        }

        $activeGateway = $this->gatewayConfigService->resolveActiveGateway();
        $walletService = app(PartnerWalletService::class);
        $account = $walletService->getOrCreateWalletAccount($partner->id);

        return DB::transaction(function () use ($partner, $account, $roundedAmount, $context, $activeGateway): array {
            $settings = $this->financeService->getFinanceSettings();
            $idempotencyKey = 'PWR-'.strtoupper(Str::random(16));

            $recharge = PartnerWalletRecharge::query()->create([
                'wallet_account_id' => $account->id,
                'partner_id' => $partner->id,
                'amount' => number_format($roundedAmount, 2, '.', ''),
                'gateway' => $activeGateway['provider_key'],
                'idempotency_key' => $idempotencyKey,
                'status' => PartnerWalletRecharge::STATUS_PENDING,
                'metadata' => ['environment' => $activeGateway['environment']],
            ]);

            $payment = Payment::query()->create([
                'payment_number' => $this->generateUniqueNumber('PAY', Payment::class, 'payment_number'),
                'payment_purpose' => 'wallet_recharge',
                'booking_id' => null,
                'customer_subscription_id' => null,
                'partner_wallet_recharge_id' => $recharge->id,
                'customer_id' => $partner->id,
                'mistri_id' => $partner->id,
                'payment_method' => PaymentMethod::OnlineGateway,
                'status' => PaymentStatus::Initiated,
                'amount' => $roundedAmount,
                'refunded_amount' => 0,
                'currency' => $settings['currency'],
                'gateway_key' => $activeGateway['provider_key'],
                'gateway_environment' => $activeGateway['environment'],
            ]);

            $order = $activeGateway['adapter']->createOrder(
                $payment,
                $activeGateway['credentials'],
                $activeGateway['environment'],
                $context
            );

            $payment->update([
                'status' => PaymentStatus::Initiated,
                'gateway_order_id' => $order['gateway_order_id'],
                'gateway_session_id' => $order['gateway_session_id'],
                'gateway_status' => $order['gateway_status'],
                'checkout_url' => $order['checkout_url'],
            ]);

            $recharge->update([
                'gateway_order_id' => $order['gateway_order_id'],
            ]);

            $this->recordTransaction(
                payment: $payment,
                actor: $partner,
                type: 'initiation',
                status: PaymentStatus::Initiated->value,
                amount: (float) $payment->amount,
                reference: $order['gateway_order_id'],
                remarks: "Partner wallet recharge initiated via {$activeGateway['adapter']->label()} ({$activeGateway['environment']})"
            );

            $this->notifyPartnerWallet(
                $partner->id,
                'Wallet Recharge Initiated',
                "Wallet recharge of ₹{$recharge->amount} initiated via {$activeGateway['adapter']->label()}.",
                "recharge.{$recharge->id}.initiated"
            );

            $this->activityLogger->log(
                action: 'wallet_recharge.initiated',
                summary: "Initiated {$activeGateway['adapter']->label()} wallet recharge #{$recharge->id} for {$recharge->amount}",
                actor: $partner,
                subject: $recharge,
                newValues: ['provider_code' => $activeGateway['provider_key'], 'status' => PartnerWalletRecharge::STATUS_PENDING]
            );

            return [
                'recharge' => $recharge->fresh(['payment']),
                'payment' => $payment->fresh(['transactions']),
                'checkout' => $order['client_payload'],
            ];
        });
    }

    /**
     * Verify a Partner's wallet recharge callback server-side.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyWalletRechargeCallback(PartnerWalletRecharge $recharge, User $partner, array $payload): PartnerWalletRecharge
    {
        if ((int) $recharge->partner_id !== (int) $partner->id) {
            throw ValidationException::withMessages([
                'recharge_id' => 'You are not authorized to verify this wallet recharge.',
            ]);
        }

        $payment = $recharge->payment()->firstOrFail();
        $this->verifyClientCallback($payment, $partner, $payload);

        $fresh = $recharge->fresh(['payment']);
        if (! empty($fresh->metadata['reconciliation_required'])) {
            throw ValidationException::withMessages([
                'amount' => 'Payment amount mismatch detected. Recharge flagged for Admin reconciliation.',
            ]);
        }

        return $fresh;
    }

    /**
     * Verify a Customer subscription callback server-side (signature + gateway status API).
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyCustomerSubscriptionCallback(CustomerSubscription $subscription, User $customer, array $payload): CustomerSubscription
    {
        if ((int) $subscription->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'subscription_id' => 'You are not authorized to verify this subscription payment.',
            ]);
        }

        $payment = Payment::query()
            ->where('customer_subscription_id', $subscription->id)
            ->where('payment_purpose', 'subscription')
            ->latest('id')
            ->firstOrFail();

        $verifiedPayment = $this->verifySubscriptionPaymentCallback($payment, $customer, $payload);

        if ($verifiedPayment->status === PaymentStatus::Paid) {
            return app(SubscriptionService::class)->activateFromPayment($verifiedPayment, $customer);
        }

        return $subscription->fresh('plan');
    }

    /**
     * Verify a Partner subscription callback server-side (signature + gateway status API).
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyPartnerSubscriptionCallback(PartnerSubscription $subscription, User $partner, array $payload): PartnerSubscription
    {
        if ((int) $subscription->partner_id !== (int) $partner->id) {
            throw ValidationException::withMessages([
                'subscription_id' => 'You are not authorized to verify this partner subscription payment.',
            ]);
        }

        $payment = Payment::query()
            ->where('partner_subscription_id', $subscription->id)
            ->where('payment_purpose', 'subscription')
            ->latest('id')
            ->firstOrFail();

        $verifiedPayment = $this->verifySubscriptionPaymentCallback($payment, $partner, $payload);

        if ($verifiedPayment->status === PaymentStatus::Paid) {
            return app(SubscriptionService::class)->activatePartnerFromPayment($verifiedPayment, $partner);
        }

        return $subscription->fresh('plan');
    }

    /**
     * Mark a pending subscription payment as failed or cancelled when checkout fails/aborts.
     */
    public function markSubscriptionPaymentFailed(Payment $payment, User $actor, string $reason, bool $cancelled = false): Payment
    {
        if ((int) $payment->customer_id !== (int) $actor->id || $payment->payment_purpose !== 'subscription') {
            throw ValidationException::withMessages([
                'payment_id' => 'Unauthorized subscription payment access.',
            ]);
        }

        return $this->applyNormalizedGatewayStatus(
            payment: $payment,
            targetStatus: $cancelled ? PaymentStatus::Cancelled : PaymentStatus::Failed,
            gatewayPaymentId: $payment->gateway_payment_id,
            gatewayStatus: $cancelled ? 'cancelled' : $reason,
            actor: $actor,
            source: 'checkout_client'
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function verifySubscriptionPaymentCallback(Payment $payment, User $actor, array $payload): Payment
    {
        if ((int) $payment->customer_id !== (int) $actor->id || $payment->payment_purpose !== 'subscription') {
            throw ValidationException::withMessages([
                'payment_id' => 'Unauthorized payment access.',
            ]);
        }

        if (in_array($payment->status, [
            PaymentStatus::Paid,
            PaymentStatus::PartiallyRefunded,
            PaymentStatus::Refunded,
        ], true)) {
            return $payment;
        }

        $resolved = $this->gatewayConfigService->resolveProviderForPayment($payment);

        $verification = $resolved['adapter']->verifyCallback(
            $payment,
            $payload,
            $resolved['credentials'],
            $resolved['environment']
        );

        if (! $verification['verified']) {
            throw ValidationException::withMessages([
                'signature' => 'Payment signature verification failed.',
            ]);
        }

        try {
            $gatewayStatus = $resolved['adapter']->fetchPaymentStatus(
                $payment,
                $resolved['credentials'],
                $resolved['environment']
            );
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages([
                'payment' => $e->getMessage(),
            ]);
        }

        $resolvedPaymentId = $gatewayStatus['gateway_payment_id'] ?: $verification['gateway_payment_id'];
        if (
            $verification['gateway_payment_id']
            && $gatewayStatus['gateway_payment_id']
            && $verification['gateway_payment_id'] !== $gatewayStatus['gateway_payment_id']
        ) {
            throw ValidationException::withMessages([
                'payment_id' => 'Gateway payment ID mismatch detected during verification.',
            ]);
        }

        return $this->applyNormalizedGatewayStatus(
            payment: $payment,
            targetStatus: $gatewayStatus['status'],
            gatewayPaymentId: $resolvedPaymentId,
            gatewayStatus: $gatewayStatus['gateway_status'],
            actor: $actor,
            source: 'callback_verified'
        );
    }

    /**
     * Verify a client callback/redirect payload against the payment's original provider.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyClientCallback(Payment $payment, User $customer, array $payload): Payment
    {
        if ((int) $payment->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'payment_id' => 'Unauthorized payment access.',
            ]);
        }

        $resolved = $this->gatewayConfigService->resolveProviderForPayment($payment);
        $verification = $resolved['adapter']->verifyCallback(
            $payment,
            $payload,
            $resolved['credentials'],
            $resolved['environment']
        );

        if (! $verification['verified']) {
            throw ValidationException::withMessages([
                'signature' => 'Payment signature verification failed.',
            ]);
        }

        return $this->applyNormalizedGatewayStatus(
            payment: $payment,
            targetStatus: $verification['status'],
            gatewayPaymentId: $verification['gateway_payment_id'],
            gatewayStatus: $verification['gateway_status'],
            actor: $customer,
            source: 'callback'
        );
    }

    /**
     * Process an incoming provider webhook with signature verification and idempotency.
     *
     * @param  array<string, string|array<int, string>|null>  $headers
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, http_status: int, status: string, message: string}
     */
    public function handleWebhook(string $providerKey, string $rawBody, array $headers, array $payload): array
    {
        $resolved = $this->gatewayConfigService->resolveProviderByKey($providerKey);
        $adapter = $resolved['adapter'];

        $parsed = $adapter->parseWebhookPayload($payload, $headers);
        $eventId = $parsed['event_id'];

        $signatureValid = $adapter->verifyWebhookSignature(
            $rawBody,
            $headers,
            $resolved['credentials'],
            $resolved['environment']
        );

        if (! $signatureValid) {
            PaymentWebhookLog::query()->firstOrCreate(
                ['provider_key' => $providerKey, 'event_id' => $eventId.'_invalid_'.substr(hash('sha256', $rawBody), 0, 8)],
                [
                    'event_type' => $parsed['event_type'],
                    'gateway_order_id' => $parsed['gateway_order_id'],
                    'signature_valid' => false,
                    'processing_status' => 'rejected',
                    'error_message' => 'Invalid webhook signature.',
                    'created_at' => now(),
                ]
            );

            $this->activityLogger->log(
                action: 'webhook.rejected',
                summary: "Rejected invalid {$adapter->label()} webhook signature",
                newValues: ['provider_code' => $providerKey, 'status' => 'rejected']
            );

            return [
                'ok' => false,
                'http_status' => 401,
                'status' => 'rejected',
                'message' => 'Invalid webhook signature.',
            ];
        }

        return DB::transaction(function () use ($providerKey, $adapter, $parsed, $eventId): array {
            $existingLog = PaymentWebhookLog::query()
                ->where('provider_key', $providerKey)
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($existingLog) {
                return [
                    'ok' => true,
                    'http_status' => 200,
                    'status' => 'duplicate',
                    'message' => 'Webhook event already processed.',
                ];
            }

            $gatewayOrderId = $parsed['gateway_order_id'];
            $payment = $gatewayOrderId
                ? Payment::query()
                    ->where('gateway_key', $providerKey)
                    ->where(function ($q) use ($gatewayOrderId) {
                        $q->where('gateway_order_id', $gatewayOrderId)
                            ->orWhere('payment_number', $gatewayOrderId);
                    })
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $payment) {
                PaymentWebhookLog::query()->create([
                    'provider_key' => $providerKey,
                    'event_id' => $eventId,
                    'event_type' => $parsed['event_type'],
                    'gateway_order_id' => $gatewayOrderId,
                    'signature_valid' => true,
                    'processing_status' => 'ignored',
                    'error_message' => 'Matching payment record not found.',
                    'processed_at' => now(),
                    'created_at' => now(),
                ]);

                return [
                    'ok' => true,
                    'http_status' => 200,
                    'status' => 'ignored',
                    'message' => 'No matching payment found.',
                ];
            }

            $this->applyNormalizedGatewayStatus(
                payment: $payment,
                targetStatus: $parsed['status'],
                gatewayPaymentId: $parsed['gateway_payment_id'],
                gatewayStatus: $parsed['gateway_status'],
                actor: null,
                source: 'webhook'
            );

            PaymentWebhookLog::query()->create([
                'provider_key' => $providerKey,
                'event_id' => $eventId,
                'event_type' => $parsed['event_type'],
                'gateway_order_id' => $gatewayOrderId,
                'payment_id' => $payment->id,
                'signature_valid' => true,
                'processing_status' => 'processed',
                'processed_at' => now(),
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'webhook.processed',
                summary: "Processed {$adapter->label()} webhook for {$payment->payment_number} ({$parsed['gateway_status']})",
                subject: $payment,
                newValues: ['provider_code' => $providerKey, 'status' => $parsed['status']->value]
            );

            return [
                'ok' => true,
                'http_status' => 200,
                'status' => 'processed',
                'message' => 'Webhook processed successfully.',
            ];
        });
    }

    /**
     * Fetch live status from the payment's original gateway and reconcile.
     */
    public function syncPaymentStatus(Payment $payment, ?User $actor = null): Payment
    {
        $resolved = $this->gatewayConfigService->resolveProviderForPayment($payment);
        $status = $resolved['adapter']->fetchPaymentStatus(
            $payment,
            $resolved['credentials'],
            $resolved['environment']
        );

        return $this->applyNormalizedGatewayStatus(
            payment: $payment,
            targetStatus: $status['status'],
            gatewayPaymentId: $status['gateway_payment_id'],
            gatewayStatus: $status['gateway_status'],
            actor: $actor,
            source: 'status_sync'
        );
    }

    protected function applyNormalizedGatewayStatus(
        Payment $payment,
        PaymentStatus $targetStatus,
        ?string $gatewayPaymentId,
        string $gatewayStatus,
        ?User $actor,
        string $source
    ): Payment {
        return DB::transaction(function () use ($payment, $targetStatus, $gatewayPaymentId, $gatewayStatus, $actor, $source): Payment {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            // Never downgrade a settled or refunded payment, but still reconcile pending wallet recharges.
            if (in_array($locked->status, [
                PaymentStatus::Paid,
                PaymentStatus::PartiallyRefunded,
                PaymentStatus::Refunded,
            ], true)) {
                if ($locked->payment_purpose === 'wallet_recharge' && $locked->partner_wallet_recharge_id !== null) {
                    $this->reconcileWalletRechargePayment(
                        $locked,
                        PaymentStatus::Paid,
                        $gatewayPaymentId ?: $locked->gateway_payment_id,
                        $actor,
                        $source
                    );
                }

                return $locked->fresh(['booking', 'transactions', 'earning', 'refunds']);
            }

            $updates = [
                'gateway_status' => $gatewayStatus,
            ];

            if ($gatewayPaymentId) {
                $updates['gateway_payment_id'] = $gatewayPaymentId;
                $updates['reference_number'] = $gatewayPaymentId;
            }

            if ($targetStatus === PaymentStatus::Paid) {
                $hasTargetScope = $locked->booking_id !== null
                    || $locked->customer_subscription_id !== null
                    || $locked->partner_subscription_id !== null
                    || $locked->partner_wallet_recharge_id !== null;

                $duplicatePaid = $hasTargetScope && Payment::query()
                    ->when($locked->booking_id !== null, fn ($q) => $q->where('booking_id', $locked->booking_id))
                    ->when($locked->customer_subscription_id !== null, fn ($q) => $q->where('customer_subscription_id', $locked->customer_subscription_id))
                    ->when($locked->partner_subscription_id !== null, fn ($q) => $q->where('partner_subscription_id', $locked->partner_subscription_id))
                    ->when($locked->partner_wallet_recharge_id !== null, fn ($q) => $q->where('partner_wallet_recharge_id', $locked->partner_wallet_recharge_id))
                    ->whereKeyNot($locked->id)
                    ->whereIn('status', [
                        PaymentStatus::Paid->value,
                        PaymentStatus::PartiallyRefunded->value,
                        PaymentStatus::Refunded->value,
                    ])
                    ->exists();

                if ($duplicatePaid) {
                    throw ValidationException::withMessages([
                        'payment' => 'Target record already has a paid payment.',
                    ]);
                }

                $updates['status'] = PaymentStatus::Paid;
                $updates['paid_at'] = now();
            } elseif (in_array($targetStatus, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                $updates['status'] = $targetStatus;
            }

            $locked->update($updates);

            $this->recordTransaction(
                payment: $locked,
                actor: $actor,
                type: $targetStatus === PaymentStatus::Paid ? 'settlement' : $source,
                status: $locked->status->value,
                amount: (float) $locked->amount,
                reference: $gatewayPaymentId ?? $locked->gateway_order_id,
                remarks: "Gateway {$source}: {$gatewayStatus}"
            );

            if ($locked->payment_purpose === 'subscription' && $locked->customer_subscription_id !== null) {
                if ($targetStatus === PaymentStatus::Paid) {
                    app(SubscriptionService::class)->activateFromPayment($locked, $actor);
                } elseif (in_array($targetStatus, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                    app(SubscriptionService::class)->markPaymentFailed($locked, $actor, "Gateway {$source}: {$gatewayStatus}");
                }
            } elseif ($locked->payment_purpose === 'subscription' && $locked->partner_subscription_id !== null) {
                if ($targetStatus === PaymentStatus::Paid) {
                    app(SubscriptionService::class)->activatePartnerFromPayment($locked, $actor);
                } elseif (in_array($targetStatus, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                    app(SubscriptionService::class)->markPartnerPaymentFailed($locked, $actor, "Gateway {$source}: {$gatewayStatus}");
                }
            } elseif ($locked->payment_purpose === 'wallet_recharge' && $locked->partner_wallet_recharge_id !== null) {
                $this->reconcileWalletRechargePayment($locked, $targetStatus, $gatewayPaymentId, $actor, $source);
            } elseif ($targetStatus === PaymentStatus::Paid && $locked->mistri_id && ! $locked->earning()->exists()) {
                $booking = Booking::query()->with('service')->find($locked->booking_id);
                if ($booking && $booking->status === BookingStatus::Completed) {
                    $rule = $this->financeService->resolveActiveRuleForBooking($booking);
                    if ($rule) {
                        $gross = round((float) $locked->amount, 2);
                        $commission = $this->financeService->calculateCommissionAmount($gross, $rule);
                        $net = round(max(0, $gross - $commission), 2);

                        MistriEarning::query()->create([
                            'booking_id' => $booking->id,
                            'payment_id' => $locked->id,
                            'mistri_id' => $locked->mistri_id,
                            'commission_rule_id' => $rule->id,
                            'gross_amount' => $gross,
                            'commission_type_snapshot' => $rule->commission_type,
                            'commission_rate_snapshot' => $rule->commission_value,
                            'commission_amount' => $commission,
                            'net_amount' => $net,
                            'status' => 'available',
                            'calculated_at' => now(),
                        ]);
                    }
                }
            }

            return $locked->fresh(['booking', 'transactions', 'earning', 'refunds']);
        });
    }

    protected function recordTransaction(
        Payment $payment,
        ?User $actor,
        string $type,
        string $status,
        float $amount,
        ?string $reference = null,
        ?string $remarks = null
    ): PaymentTransaction {
        return PaymentTransaction::query()->create([
            'transaction_number' => $this->generateUniqueNumber('TXN', PaymentTransaction::class, 'transaction_number'),
            'payment_id' => $payment->id,
            'actor_id' => $actor?->id,
            'type' => $type,
            'status' => $status,
            'amount' => round($amount, 2),
            'reference' => $reference,
            'remarks' => $remarks,
            'created_at' => now(),
        ]);
    }

    protected function generateUniqueNumber(string $prefix, string $modelClass, string $column): string
    {
        do {
            $candidate = sprintf('%s-%s-%s', $prefix, now()->format('Ymd'), strtoupper(Str::random(6)));
        } while ($modelClass::query()->where($column, $candidate)->exists());

        return $candidate;
    }

    protected function reconcileWalletRechargePayment(
        Payment $payment,
        PaymentStatus $targetStatus,
        ?string $gatewayPaymentId,
        ?User $actor,
        string $source
    ): void {
        $recharge = PartnerWalletRecharge::query()
            ->whereKey($payment->partner_wallet_recharge_id)
            ->lockForUpdate()
            ->first();

        if ($recharge === null) {
            return;
        }

        if ($recharge->status === PartnerWalletRecharge::STATUS_PAID) {
            return;
        }

        $paymentPaise = (int) round((float) $payment->amount * 100);
        $rechargePaise = (int) round((float) $recharge->amount * 100);

        if ($paymentPaise !== $rechargePaise) {
            $meta = is_array($recharge->metadata) ? $recharge->metadata : [];
            $meta['reconciliation_required'] = true;
            $meta['amount_mismatch'] = ['payment' => (string) $payment->amount, 'recharge' => (string) $recharge->amount];
            $recharge->update(['metadata' => $meta]);

            $this->activityLogger->log(
                action: 'wallet_recharge.amount_mismatch',
                summary: "Amount mismatch on wallet recharge #{$recharge->id} ({$source})",
                actor: $actor,
                subject: $recharge,
            );

            return;
        }

        if ($targetStatus === PaymentStatus::Paid) {
            $recharge->update([
                'status' => PartnerWalletRecharge::STATUS_PAID,
                'gateway_payment_id' => $gatewayPaymentId ?: $recharge->gateway_payment_id,
                'verified_at' => now(),
            ]);

            $applied = app(PartnerWalletService::class)->applyVerifiedRecharge($recharge, $actor);
            $meta = is_array($applied->metadata) ? $applied->metadata : [];

            $this->notifyPartnerWallet(
                (int) $recharge->partner_id,
                'Wallet Recharge Successful',
                "Your wallet recharge of ₹{$recharge->amount} has been verified.",
                "recharge.{$recharge->id}.paid"
            );

            if ((float) ($meta['outstanding_settled'] ?? 0) > 0) {
                $this->notifyPartnerWallet(
                    (int) $recharge->partner_id,
                    'Outstanding Commission Settled',
                    "₹{$meta['outstanding_settled']} was settled toward outstanding platform commission and ₹{$meta['wallet_credited']} credited to your wallet.",
                    "recharge.{$recharge->id}.outstanding_settled"
                );
            }
        } elseif (in_array($targetStatus, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
            $recharge->update([
                'status' => $targetStatus === PaymentStatus::Cancelled
                    ? PartnerWalletRecharge::STATUS_CANCELLED
                    : PartnerWalletRecharge::STATUS_FAILED,
            ]);

            $this->notifyPartnerWallet(
                (int) $recharge->partner_id,
                'Wallet Recharge Failed',
                "Your wallet recharge of ₹{$recharge->amount} was not completed ({$targetStatus->value}).",
                "recharge.{$recharge->id}.failed"
            );
        }
    }

    protected function notifyPartnerWallet(int $partnerId, string $title, string $message, string $idempotencyKey): void
    {
        if (NotificationDeliveryLog::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        NotificationDeliveryLog::query()->create([
            'recipient_id' => $partnerId,
            'recipient_type' => 'mistri',
            'channel' => 'in_app',
            'notification_type' => 'partner_wallet',
            'title' => $title,
            'message' => $message,
            'status' => 'delivered',
            'idempotency_key' => $idempotencyKey,
            'sent_at' => now(),
            'delivered_at' => now(),
        ]);
    }

    /**
     * Build a consistent client checkout payload when resuming an existing initiated payment.
     *
     * @param  array{provider_key: string, environment: string, credentials: array<string, mixed>}  $resolved
     * @return array<string, mixed>
     */
    protected function buildResumedCheckoutPayload(Payment $payment, array $resolved): array
    {
        if ($resolved['provider_key'] === 'razorpay') {
            $keyId = trim((string) ($resolved['credentials']['key_id'] ?? ''));

            if ($keyId === '' || ($resolved['environment'] === 'production' && str_starts_with($keyId, 'rzp_test_'))) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Razorpay public key configuration is missing or invalid.',
                ]);
            }

            $payload = [
                'provider' => 'razorpay',
                'key_id' => $keyId,
                'order_id' => (string) $payment->gateway_order_id,
                'amount_paise' => (int) round((float) $payment->amount * 100),
                'currency' => (string) $payment->currency,
            ];

            if (filled($payment->payment_number)) {
                $payload['receipt'] = (string) $payment->payment_number;
            }

            return $payload;
        }

        return [
            'provider' => $resolved['provider_key'],
            'order_id' => $payment->gateway_order_id,
            'session_id' => $payment->gateway_session_id,
            'checkout_url' => $payment->checkout_url,
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
        ];
    }
}
