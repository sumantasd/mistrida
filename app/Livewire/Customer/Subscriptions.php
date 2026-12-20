<?php

namespace App\Livewire\Customer;

use App\Enums\PaymentStatus;
use App\Models\CustomerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Services\Admin\SubscriptionService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Subscriptions extends Component
{
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;
    public ?array $pendingCheckout = null;
    public ?int $pendingPaymentId = null;
    public ?int $pendingSubscriptionId = null;

    public function mount(OnlinePaymentService $paymentService): void
    {
        $customer = auth()->user();
        if (! $customer || ! $customer->hasRole('customer')) {
            return;
        }

        $paymentId = request()->integer('payment_id');
        if ($paymentId > 0) {
            $payment = Payment::query()
                ->where('customer_id', $customer->id)
                ->where('payment_purpose', 'subscription')
                ->whereNotNull('customer_subscription_id')
                ->find($paymentId);

            if ($payment) {
                $this->pendingPaymentId = $payment->id;
                $this->pendingSubscriptionId = $payment->customer_subscription_id;
                $this->syncStatusAndSetMessage($payment, $customer, $paymentService);
            }
        }
    }

    public function subscribe(int $planId, SubscriptionService $service): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
        $this->pendingCheckout = null;
        $this->pendingPaymentId = null;
        $this->pendingSubscriptionId = null;

        $customer = auth()->user();
        if (! $customer || ! $customer->hasRole('customer')) {
            abort(403);
        }

        try {
            $plan = SubscriptionPlan::query()
                ->forCustomer()
                ->where('is_active', true)
                ->where('is_free_default', false)
                ->find($planId);

            if (! $plan) {
                $this->errorMessage = 'Selected plan is not available.';
                return;
            }

            $current = $service->getCurrentSubscription($customer);
            $result = $service->initiatePurchase($customer, $plan, [
                'channel' => 'web',
                'return_url' => route('customer.subscriptions'),
            ], $current->isPremium() ? $current : null);

            $subscription = $result['subscription'];
            $payment = $result['payment'];
            $checkout = $result['checkout'] ?? null;

            $this->pendingPaymentId = $payment?->id;
            $this->pendingSubscriptionId = $subscription->id;
            $this->pendingCheckout = $checkout;

            if (($checkout['provider'] ?? null) === 'razorpay') {
                $this->dispatch('open-razorpay-checkout', payload: [
                    'key' => (string) ($checkout['key_id'] ?? ''),
                    'amount' => (int) ($checkout['amount_paise'] ?? 0),
                    'currency' => (string) ($checkout['currency'] ?? 'INR'),
                    'name' => 'Mistri Da Care',
                    'description' => "{$plan->name} ({$plan->duration_days} Days)",
                    'order_id' => (string) ($checkout['order_id'] ?? ''),
                    'subscription_id' => $subscription->id,
                    'payment_id' => $payment?->id,
                    'prefill' => [
                        'name' => (string) $customer->name,
                        'email' => (string) ($customer->email ?? ''),
                        'contact' => (string) ($customer->phone ?? ''),
                    ],
                    'theme' => ['color' => '#FF6B00'],
                ]);
                $this->flashMessage = 'Razorpay Checkout opened. Complete payment to activate your membership.';
                return;
            }

            if (($checkout['provider'] ?? null) === 'cashfree' && ! empty($checkout['payment_session_id'])) {
                $this->dispatch('open-cashfree-checkout', payload: [
                    'payment_session_id' => (string) $checkout['payment_session_id'],
                    'environment' => (string) ($checkout['environment'] ?? 'sandbox'),
                    'subscription_id' => $subscription->id,
                    'payment_id' => $payment?->id,
                ]);
                $this->flashMessage = 'Cashfree Checkout opened. Complete payment to activate your membership.';
                return;
            }

            if (! empty($checkout['checkout_url'])) {
                $this->redirect($checkout['checkout_url']);
                return;
            }

            $this->flashMessage = 'Subscription payment initiated. Complete verification to activate your plan.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function verifyRazorpayCallback(int $subscriptionId, array $payload, OnlinePaymentService $paymentService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        $customer = auth()->user();
        if (! $customer || ! $customer->hasRole('customer')) {
            abort(403);
        }

        $subscription = CustomerSubscription::query()
            ->where('customer_id', $customer->id)
            ->findOrFail($subscriptionId);

        try {
            $verified = $paymentService->verifyCustomerSubscriptionCallback($subscription, $customer, $payload);
            $this->pendingCheckout = null;
            $this->pendingPaymentId = null;
            $this->pendingSubscriptionId = null;

            if ($verified->status === 'active') {
                $this->flashMessage = sprintf(
                    '%s (₹%s) activated! Valid from %s to %s.',
                    $verified->plan?->name ?? 'Mistri Da Care',
                    number_format((float) $verified->price_snapshot, 0),
                    $verified->starts_at?->timezone('Asia/Kolkata')->format('d M Y') ?? 'Today',
                    $verified->ends_at?->timezone('Asia/Kolkata')->format('d M Y') ?? '—'
                );
            } else {
                $this->pendingPaymentId = Payment::query()
                    ->where('customer_subscription_id', $verified->id)
                    ->latest('id')
                    ->value('id');
                $this->pendingSubscriptionId = $verified->id;
                $this->flashMessage = "Payment status: {$verified->status}. Click Verify Payment Status to sync.";
            }
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function handleCheckoutDismissed(int $subscriptionId): void
    {
        $this->flashMessage = null;
        $this->errorMessage = 'Payment checkout was closed before completion. You can retry or verify payment status if money was debited.';
    }

    public function markCheckoutFailed(int $subscriptionId, string $reason, OnlinePaymentService $paymentService): void
    {
        $this->flashMessage = null;
        $customer = auth()->user();
        if (! $customer || ! $customer->hasRole('customer')) {
            return;
        }

        $payment = Payment::query()
            ->where('customer_id', $customer->id)
            ->where('customer_subscription_id', $subscriptionId)
            ->where('payment_purpose', 'subscription')
            ->latest('id')
            ->first();

        if ($payment && ! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded], true)) {
            try {
                $paymentService->markSubscriptionPaymentFailed($payment, $customer, $reason);
            } catch (\Throwable) {
                // Keep UI responsive
            }
        }

        $this->pendingCheckout = null;
        $this->errorMessage = $reason !== '' ? $reason : 'Payment failed or was cancelled. Your account remains on its current plan.';
    }

    public function cancelCurrent(SubscriptionService $service): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        $customer = auth()->user();
        if (! $customer || ! $customer->hasRole('customer')) {
            abort(403);
        }

        try {
            $current = $service->getCurrentSubscription($customer);
            if ($current->billing_interval_snapshot === 'free') {
                return;
            }
            $service->cancelByCustomer($current, $customer, 'Cancelled from customer portal');
            $this->flashMessage = 'Subscription cancelled. You have been moved to the Free tier.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function verifyPendingPayment(OnlinePaymentService $paymentService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        if (! $this->pendingPaymentId) {
            return;
        }

        $payment = Payment::query()
            ->where('customer_id', auth()->id())
            ->where('payment_purpose', 'subscription')
            ->findOrFail($this->pendingPaymentId);

        $this->syncStatusAndSetMessage($payment, auth()->user(), $paymentService);
    }

    protected function syncStatusAndSetMessage(Payment $payment, \App\Models\User $customer, OnlinePaymentService $paymentService): void
    {
        try {
            $synced = $paymentService->syncPaymentStatus($payment, $customer);

            if ($synced->status === PaymentStatus::Paid) {
                $this->pendingCheckout = null;
                $this->pendingPaymentId = null;
                $this->pendingSubscriptionId = null;
                $sub = $synced->customerSubscription()->with('plan')->first();
                $this->flashMessage = $sub
                    ? sprintf(
                        '%s (₹%s) activated! Valid from %s to %s.',
                        $sub->plan?->name ?? 'Mistri Da Care',
                        number_format((float) $sub->price_snapshot, 0),
                        $sub->starts_at?->timezone('Asia/Kolkata')->format('d M Y') ?? 'Today',
                        $sub->ends_at?->timezone('Asia/Kolkata')->format('d M Y') ?? '—'
                    )
                    : 'Payment verified and subscription activated.';
            } elseif (in_array($synced->status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                $this->pendingCheckout = null;
                $this->pendingPaymentId = null;
                $this->pendingSubscriptionId = null;
                $this->errorMessage = "Payment {$synced->status->value}. Your subscription was not activated.";
            } else {
                $this->flashMessage = 'Payment is still pending confirmation from the gateway. Please verify again shortly.';
            }
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(SubscriptionService $service, GatewayConfigService $gatewayConfig): View
    {
        $customer = auth()->user();
        $current = $service->getCurrentSubscription($customer);
        $plans = SubscriptionPlan::query()
            ->forCustomer()
            ->where('is_active', true)
            ->where('is_free_default', false)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $remainingDays = ($current->isPremium() && $current->ends_at)
            ? max(0, (int) \Carbon\CarbonImmutable::now('Asia/Kolkata')->startOfDay()->diffInDays($current->ends_at->timezone('Asia/Kolkata')->startOfDay(), false))
            : null;

        $history = CustomerSubscription::query()
            ->with('plan')
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('livewire.customer.subscriptions', [
            'current' => $current,
            'remainingDays' => $remainingDays,
            'plans' => $plans,
            'history' => $history,
            'benefits' => $service->getCustomerBenefits($customer),
            'onlineEnabled' => $gatewayConfig->isSubscriptionOnlineEnabled() && $gatewayConfig->hasUsableActiveGateway(),
        ]);
    }
}
