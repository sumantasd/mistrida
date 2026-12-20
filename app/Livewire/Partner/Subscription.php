<?php

namespace App\Livewire\Partner;

use App\Enums\PaymentStatus;
use App\Models\PartnerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Services\Admin\SubscriptionService;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.partner')]
class Subscription extends Component
{
    public ?string $flashMessage = null;
    public ?string $errorMessage = null;
    public ?array $pendingCheckout = null;
    public ?int $pendingPaymentId = null;
    public ?int $pendingSubscriptionId = null;

    public function mount(OnlinePaymentService $paymentService): void
    {
        $partner = auth()->user();
        if (! $partner || ! $partner->hasRole('mistri')) {
            return;
        }

        $paymentId = request()->integer('payment_id');
        if ($paymentId > 0) {
            $payment = Payment::query()
                ->where('mistri_id', $partner->id)
                ->where('payment_purpose', 'subscription')
                ->whereNotNull('partner_subscription_id')
                ->find($paymentId);

            if ($payment) {
                $this->pendingPaymentId = $payment->id;
                $this->pendingSubscriptionId = $payment->partner_subscription_id;
                $this->syncStatusAndSetMessage($payment, $partner, $paymentService);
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

        $partner = auth()->user();
        if (! $partner || ! $partner->hasRole('mistri')) {
            abort(403);
        }

        try {
            $plan = SubscriptionPlan::query()
                ->forPartner()
                ->where('is_active', true)
                ->where('is_free_default', false)
                ->find($planId);

            if (! $plan) {
                $this->errorMessage = 'Selected plan is not available.';
                return;
            }

            $current = $service->getCurrentPartnerSubscription($partner);
            $result = $service->initiatePartnerPurchase($partner, $plan, [
                'channel' => 'web',
                'return_url' => route('partner.subscription'),
            ], ($current && $current->isCurrentlyActive()) ? $current : null);

            if ($result['payment'] === null) {
                $this->flashMessage = "Activated {$plan->name} successfully.";
                return;
            }

            $subscription = $result['subscription'];
            $payment = $result['payment'];
            $checkout = $result['checkout'] ?? null;

            $this->pendingPaymentId = $payment->id;
            $this->pendingSubscriptionId = $subscription->id;
            $this->pendingCheckout = $checkout;

            if (($checkout['provider'] ?? null) === 'razorpay') {
                $this->dispatch('open-razorpay-checkout', payload: [
                    'key' => (string) ($checkout['key_id'] ?? ''),
                    'amount' => (int) ($checkout['amount_paise'] ?? 0),
                    'currency' => (string) ($checkout['currency'] ?? 'INR'),
                    'name' => 'Mistri Da Pro',
                    'description' => "{$plan->name} ({$plan->duration_days} Days)",
                    'order_id' => (string) ($checkout['order_id'] ?? ''),
                    'subscription_id' => $subscription->id,
                    'payment_id' => $payment->id,
                    'prefill' => [
                        'name' => (string) $partner->name,
                        'email' => (string) ($partner->email ?? ''),
                        'contact' => (string) ($partner->phone ?? ''),
                    ],
                    'theme' => ['color' => '#FF6B00'],
                ]);
                $this->flashMessage = 'Razorpay Checkout opened. Complete payment to activate Mistri Da Pro.';
                return;
            }

            if (($checkout['provider'] ?? null) === 'cashfree' && ! empty($checkout['payment_session_id'])) {
                $this->dispatch('open-cashfree-checkout', payload: [
                    'payment_session_id' => (string) $checkout['payment_session_id'],
                    'environment' => (string) ($checkout['environment'] ?? 'sandbox'),
                    'subscription_id' => $subscription->id,
                    'payment_id' => $payment->id,
                ]);
                $this->flashMessage = 'Cashfree Checkout opened. Complete payment to activate Mistri Da Pro.';
                return;
            }

            if (! empty($checkout['checkout_url'])) {
                $this->redirect($checkout['checkout_url']);
                return;
            }

            $this->flashMessage = 'Partner subscription payment initiated. Complete payment to activate.';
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

        $partner = auth()->user();
        if (! $partner || ! $partner->hasRole('mistri')) {
            abort(403);
        }

        $subscription = PartnerSubscription::query()
            ->where('partner_id', $partner->id)
            ->findOrFail($subscriptionId);

        try {
            $verified = $paymentService->verifyPartnerSubscriptionCallback($subscription, $partner, $payload);
            $this->pendingCheckout = null;
            $this->pendingPaymentId = null;
            $this->pendingSubscriptionId = null;

            if ($verified->status === 'active') {
                $this->flashMessage = sprintf(
                    '%s (₹%s) activated! Valid from %s to %s.',
                    $verified->plan?->name ?? 'Mistri Da Pro',
                    number_format((float) $verified->price_snapshot, 0),
                    $verified->starts_at?->timezone('Asia/Kolkata')->format('d M Y') ?? 'Today',
                    $verified->ends_at?->timezone('Asia/Kolkata')->format('d M Y') ?? '—'
                );
            } else {
                $this->pendingPaymentId = Payment::query()
                    ->where('partner_subscription_id', $verified->id)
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
        $partner = auth()->user();
        if (! $partner || ! $partner->hasRole('mistri')) {
            return;
        }

        $payment = Payment::query()
            ->where('mistri_id', $partner->id)
            ->where('partner_subscription_id', $subscriptionId)
            ->where('payment_purpose', 'subscription')
            ->latest('id')
            ->first();

        if ($payment && ! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded], true)) {
            try {
                $paymentService->markSubscriptionPaymentFailed($payment, $partner, $reason);
            } catch (\Throwable) {
                // Keep UI responsive
            }
        }

        $this->pendingCheckout = null;
        $this->errorMessage = $reason !== '' ? $reason : 'Payment failed or was cancelled. Your account remains on its current plan.';
    }

    public function verifyPendingPayment(OnlinePaymentService $paymentService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        if (! $this->pendingPaymentId) {
            return;
        }

        $payment = Payment::query()
            ->where('mistri_id', auth()->id())
            ->where('payment_purpose', 'subscription')
            ->findOrFail($this->pendingPaymentId);

        $this->syncStatusAndSetMessage($payment, auth()->user(), $paymentService);
    }

    protected function syncStatusAndSetMessage(Payment $payment, \App\Models\User $partner, OnlinePaymentService $paymentService): void
    {
        try {
            $synced = $paymentService->syncPaymentStatus($payment, $partner);

            if ($synced->status === PaymentStatus::Paid) {
                $this->pendingCheckout = null;
                $this->pendingPaymentId = null;
                $this->pendingSubscriptionId = null;
                $sub = $synced->partnerSubscription()->with('plan')->first();
                $this->flashMessage = $sub
                    ? sprintf(
                        '%s (₹%s) activated! Valid from %s to %s.',
                        $sub->plan?->name ?? 'Mistri Da Pro',
                        number_format((float) $sub->price_snapshot, 0),
                        $sub->starts_at?->timezone('Asia/Kolkata')->format('d M Y') ?? 'Today',
                        $sub->ends_at?->timezone('Asia/Kolkata')->format('d M Y') ?? '—'
                    )
                    : 'Payment verified and partner subscription activated.';
            } elseif (in_array($synced->status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                $this->pendingCheckout = null;
                $this->pendingPaymentId = null;
                $this->pendingSubscriptionId = null;
                $this->errorMessage = "Payment {$synced->status->value}. Your partner subscription was not activated.";
            } else {
                $this->flashMessage = 'Payment is still pending confirmation from the gateway. Please verify again shortly.';
            }
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(SubscriptionService $service, GatewayConfigService $gatewayConfig): View
    {
        $partner = auth()->user();
        $current = $service->getCurrentPartnerSubscription($partner);
        $plans = $service->getPartnerPlans();
        $history = PartnerSubscription::query()
            ->with('plan')
            ->where('partner_id', $partner->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('livewire.partner.subscription', [
            'current' => $current,
            'plans' => $plans,
            'history' => $history,
            'onlineEnabled' => $gatewayConfig->isSubscriptionOnlineEnabled() && $gatewayConfig->hasUsableActiveGateway(),
        ]);
    }
}
