<?php

namespace App\Services\Admin;

use App\Enums\PaymentStatus;
use App\Models\CustomerSubscription;
use App\Models\PartnerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public const BILLING_INTERVALS = ['free', 'custom', 'monthly', 'quarterly', 'yearly'];

    public const USER_TYPES = ['customer', 'partner'];

    public const STATUSES = ['pending', 'active', 'expired', 'cancelled', 'failed'];

    public function __construct(
        protected ActivityLogger $activityLogger,
        protected NotificationManagementService $notificationService,
        protected SystemSettingsService $settingsService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePlans(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = SubscriptionPlan::query()
            ->withCount(['subscriptions', 'partnerSubscriptions'])
            ->orderBy('display_order')
            ->orderBy('id');

        if (($userType = trim((string) ($filters['user_type'] ?? ''))) !== '' && in_array($userType, self::USER_TYPES, true)) {
            $query->where('user_type', $userType);
        }

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if (($interval = trim((string) ($filters['billing_interval'] ?? ''))) !== '') {
            $query->where('billing_interval', $interval);
        }

        if (($status = (string) ($filters['status'] ?? '')) !== '') {
            $query->where('is_active', $status === 'active');
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function savePlan(array $data, User $actor, ?SubscriptionPlan $plan = null): SubscriptionPlan
    {
        $name = trim((string) $data['name']);
        $slug = Str::slug(trim((string) ($data['slug'] ?? $name)));
        $userType = (string) ($data['user_type'] ?? ($plan?->user_type ?? 'customer'));
        $interval = (string) ($data['billing_interval'] ?? 'custom');
        $isFreeDefault = (bool) ($data['is_free_default'] ?? false);
        $price = $isFreeDefault ? 0.00 : round((float) ($data['price'] ?? 0), 2);
        $durationDays = (int) ($data['duration_days'] ?? match ($interval) {
            'monthly' => 30,
            'quarterly' => 90,
            'yearly' => 365,
            'free' => 36500,
            default => 30,
        });

        if (! in_array($userType, self::USER_TYPES, true)) {
            throw ValidationException::withMessages(['user_type' => 'Invalid plan user type.']);
        }

        if (! in_array($interval, self::BILLING_INTERVALS, true)) {
            throw ValidationException::withMessages(['billing_interval' => 'Invalid billing interval.']);
        }

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'Plan slug is required.']);
        }

        if (! $isFreeDefault && $price < 0) {
            throw ValidationException::withMessages(['price' => 'Plan price cannot be negative.']);
        }

        if ($durationDays < 1) {
            throw ValidationException::withMessages(['duration_days' => 'Duration must be at least 1 day.']);
        }

        $duplicate = SubscriptionPlan::query()
            ->where('slug', $slug)
            ->when($plan !== null, fn ($q) => $q->whereKeyNot($plan->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['slug' => "A subscription plan with slug '{$slug}' already exists."]);
        }

        $benefits = $data['benefits'] ?? [];
        if (is_string($benefits)) {
            $benefits = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', $benefits) ?: [])));
        }

        return DB::transaction(function () use ($data, $actor, $plan, $name, $slug, $userType, $interval, $isFreeDefault, $price, $durationDays, $benefits): SubscriptionPlan {
            if ($isFreeDefault) {
                SubscriptionPlan::query()
                    ->when($plan !== null, fn ($q) => $q->whereKeyNot($plan->id))
                    ->where('user_type', $userType)
                    ->where('is_free_default', true)
                    ->update(['is_free_default' => false]);
            }

            $payload = [
                'name' => $name,
                'slug' => $slug,
                'user_type' => $userType,
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'billing_interval' => $interval,
                'price' => $price,
                'duration_days' => $durationDays,
                'benefits' => array_values($benefits),
                'priority_access' => (bool) ($data['priority_access'] ?? false),
                'exclusive_offers' => (bool) ($data['exclusive_offers'] ?? false),
                'special_support' => (bool) ($data['special_support'] ?? false),
                'booking_priority' => (bool) ($data['booking_priority'] ?? false),
                'featured_badge' => $userType === 'partner' && (bool) ($data['featured_badge'] ?? false),
                'premium_badge' => $userType === 'partner' && (bool) ($data['premium_badge'] ?? false),
                'profile_visibility_boost' => $userType === 'partner' && (bool) ($data['profile_visibility_boost'] ?? false),
                'search_priority' => $userType === 'partner' && (bool) ($data['search_priority'] ?? false),
                'is_free_default' => $isFreeDefault,
                'is_featured_plan' => (bool) ($data['is_featured_plan'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'display_order' => max(0, (int) ($data['display_order'] ?? 0)),
            ];

            if ($plan === null) {
                $payload['created_by'] = $actor->id;
                $saved = SubscriptionPlan::query()->create($payload);
                $this->activityLogger->log('subscription_plan.created', "Created subscription plan '{$saved->name}'", $actor, $saved);

                return $saved;
            }

            $plan->update($payload);
            $this->activityLogger->log('subscription_plan.updated', "Updated subscription plan '{$plan->name}'", $actor, $plan);

            return $plan->fresh();
        });
    }

    public function togglePlanStatus(SubscriptionPlan $plan, User $actor): SubscriptionPlan
    {
        if ($plan->is_free_default && $plan->is_active) {
            throw ValidationException::withMessages(['plan' => 'The default Free plan cannot be deactivated.']);
        }

        $plan->update(['is_active' => ! $plan->is_active]);
        $this->activityLogger->log(
            'subscription_plan.toggled',
            ($plan->is_active ? 'Activated' : 'Deactivated')." subscription plan '{$plan->name}'",
            $actor,
            $plan
        );

        return $plan->fresh();
    }

    public function updatePlanOrder(SubscriptionPlan $plan, int $displayOrder, User $actor): SubscriptionPlan
    {
        $plan->update(['display_order' => max(0, $displayOrder)]);
        $this->activityLogger->log('subscription_plan.reordered', "Updated display order for '{$plan->name}' to {$displayOrder}", $actor, $plan);

        return $plan->fresh();
    }

    public function deletePlan(SubscriptionPlan $plan, User $actor): void
    {
        if ($plan->is_free_default) {
            throw ValidationException::withMessages(['plan' => 'The default Free plan cannot be deleted.']);
        }

        $hasSubscriptions = CustomerSubscription::query()->where('plan_id', $plan->id)->exists()
            || PartnerSubscription::query()->where('plan_id', $plan->id)->exists();
        $hasPayments = Payment::query()
            ->whereHas('customerSubscription', fn ($q) => $q->where('plan_id', $plan->id))
            ->orWhereHas('partnerSubscription', fn ($q) => $q->where('plan_id', $plan->id))
            ->exists();

        if ($hasSubscriptions || $hasPayments) {
            throw ValidationException::withMessages([
                'plan' => 'Cannot delete this plan because customer subscriptions or payment records reference it. Deactivate it instead.',
            ]);
        }

        $name = $plan->name;
        $plan->delete();
        $this->activityLogger->log('subscription_plan.deleted', "Deleted subscription plan '{$name}'", $actor, oldValues: ['name' => $name]);
    }

    public function ensureFreeDefaultPlan(): SubscriptionPlan
    {
        $free = SubscriptionPlan::query()
            ->where('user_type', 'customer')
            ->where('is_free_default', true)
            ->first();
        if ($free) {
            return $free;
        }

        return SubscriptionPlan::query()->create([
            'name' => 'Free',
            'slug' => 'free',
            'user_type' => 'customer',
            'description' => 'Standard Mistri Da customer membership with access to verified Mistris.',
            'billing_interval' => 'free',
            'price' => 0.00,
            'duration_days' => 36500,
            'benefits' => ['Access to verified Mistris', 'Standard customer support'],
            'priority_access' => false,
            'exclusive_offers' => false,
            'special_support' => false,
            'booking_priority' => false,
            'is_free_default' => true,
            'is_active' => true,
            'display_order' => 0,
        ]);
    }

    public function getCurrentSubscription(User $customer): CustomerSubscription
    {
        $active = CustomerSubscription::query()
            ->with('plan')
            ->where('customer_id', $customer->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if ($active) {
            if ($active->ends_at !== null && $active->ends_at->lte(now())) {
                $this->expireSingleSubscription($active);
            } else {
                return $active;
            }
        }

        return $this->ensureFreeSubscriptionForCustomer($customer);
    }

    public function ensureFreeSubscriptionForCustomer(User $customer): CustomerSubscription
    {
        $existing = CustomerSubscription::query()
            ->with('plan')
            ->where('customer_id', $customer->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $freePlan = $this->ensureFreeDefaultPlan();

        return DB::transaction(function () use ($customer, $freePlan): CustomerSubscription {
            $sub = CustomerSubscription::query()->create([
                'subscription_number' => $this->generateSubscriptionNumber(),
                'customer_id' => $customer->id,
                'plan_id' => $freePlan->id,
                'status' => 'active',
                'price_snapshot' => 0.00,
                'billing_interval_snapshot' => 'free',
                'duration_days_snapshot' => $freePlan->duration_days,
                'priority_access_snapshot' => false,
                'exclusive_offers_snapshot' => false,
                'special_support_snapshot' => false,
                'booking_priority_snapshot' => false,
                'activation_source' => 'free_default',
                'starts_at' => now(),
                'ends_at' => null,
            ]);

            $this->recordHistory($sub, $customer->id, null, 'free_assigned', null, 'active', 'Default Free plan assigned');

            return $sub->load('plan');
        });
    }

    public function hasBenefit(User $customer, string $benefit): bool
    {
        $sub = $this->getCurrentSubscription($customer);
        if (! $sub->isPremium()) {
            return false;
        }

        return match ($benefit) {
            'priority_access' => (bool) $sub->priority_access_snapshot,
            'exclusive_offers' => (bool) $sub->exclusive_offers_snapshot,
            'special_support' => (bool) $sub->special_support_snapshot,
            'booking_priority' => (bool) $sub->booking_priority_snapshot,
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function getCustomerBenefits(User $customer): array
    {
        $sub = $this->getCurrentSubscription($customer);
        $isPremium = $sub->isPremium();

        return [
            'subscription_number' => $sub->subscription_number,
            'plan_name' => $sub->plan?->name ?? 'Free',
            'billing_interval' => $sub->billing_interval_snapshot,
            'status' => $sub->status,
            'is_premium' => $isPremium,
            'priority_access' => $isPremium && (bool) $sub->priority_access_snapshot,
            'exclusive_offers' => $isPremium && (bool) $sub->exclusive_offers_snapshot,
            'special_support' => $isPremium && (bool) $sub->special_support_snapshot,
            'booking_priority' => $isPremium && (bool) $sub->booking_priority_snapshot,
            'starts_at' => $sub->starts_at?->toIso8601String(),
            'ends_at' => $sub->ends_at?->toIso8601String(),
        ];
    }

    /**
     * Initiate a customer online subscription purchase or manual renewal.
     *
     * @param  array<string, mixed>  $context
     * @return array{subscription: CustomerSubscription, payment: Payment, checkout: array<string, mixed>}
     */
    public function initiatePurchase(User $customer, SubscriptionPlan $plan, array $context = [], ?CustomerSubscription $renewedFrom = null): array
    {
        if (! (bool) $this->getSettings()['enabled']) {
            throw ValidationException::withMessages(['subscription' => 'Subscriptions are currently disabled by administrator.']);
        }

        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => 'Selected subscription plan is not active.']);
        }

        if ($plan->user_type !== 'customer') {
            throw ValidationException::withMessages(['plan_id' => 'Selected plan is not available for customers.']);
        }

        if ($plan->is_free_default || (float) $plan->price <= 0) {
            throw ValidationException::withMessages(['plan_id' => 'Online payment is only required for paid Premium plans.']);
        }

        $subscription = DB::transaction(function () use ($customer, $plan, $renewedFrom): CustomerSubscription {
            $sub = CustomerSubscription::query()->create([
                'subscription_number' => $this->generateSubscriptionNumber(),
                'customer_id' => $customer->id,
                'plan_id' => $plan->id,
                'status' => 'pending',
                'price_snapshot' => $plan->price,
                'billing_interval_snapshot' => $plan->billing_interval,
                'duration_days_snapshot' => $plan->duration_days,
                'priority_access_snapshot' => (bool) $plan->priority_access,
                'exclusive_offers_snapshot' => (bool) $plan->exclusive_offers,
                'special_support_snapshot' => (bool) $plan->special_support,
                'booking_priority_snapshot' => (bool) $plan->booking_priority,
                'activation_source' => $renewedFrom ? 'manual_renewal' : 'online_payment',
                'renewed_from_id' => $renewedFrom?->id,
            ]);

            $this->recordHistory(
                $sub,
                $customer->id,
                $customer->id,
                $renewedFrom ? 'renewal_initiated' : 'purchase_initiated',
                null,
                'pending',
                "Initiated {$plan->name} ({$plan->billing_interval})"
            );

            return $sub;
        });

        try {
            $result = app(OnlinePaymentService::class)->initiateSubscriptionPayment($subscription, $customer, $context);
        } catch (\Throwable $e) {
            $subscription->update(['status' => 'failed']);
            $this->recordHistory($subscription, $customer->id, $customer->id, 'payment_init_failed', 'pending', 'failed', $e->getMessage());
            throw $e;
        }

        return [
            'subscription' => $subscription->fresh('plan'),
            'payment' => $result['payment'],
            'checkout' => $result['checkout'],
        ];
    }

    public function activateFromPayment(Payment $payment, ?User $actor = null): CustomerSubscription
    {
        if (! $payment->customer_subscription_id) {
            throw ValidationException::withMessages(['payment_id' => 'Payment is not linked to a subscription.']);
        }

        return DB::transaction(function () use ($payment, $actor): CustomerSubscription {
            $sub = CustomerSubscription::query()
                ->with('plan')
                ->whereKey($payment->customer_subscription_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($sub->status === 'active' && $sub->starts_at !== null) {
                return $sub;
            }

            $previousActive = CustomerSubscription::query()
                ->where('customer_id', $sub->customer_id)
                ->where('status', 'active')
                ->whereKeyNot($sub->id)
                ->lockForUpdate()
                ->get();

            foreach ($previousActive as $prev) {
                $prev->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'Superseded by new subscription '.$sub->subscription_number,
                ]);
                $this->recordHistory($prev, $prev->customer_id, $actor?->id, 'superseded', 'active', 'cancelled', 'Superseded by '.$sub->subscription_number);
            }

            $startsAt = now();
            $endsAt = $startsAt->copy()->addDays(max(1, (int) $sub->duration_days_snapshot));

            $prevStatus = $sub->status;
            $sub->update([
                'status' => 'active',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'activated_by' => $actor?->id ?? $sub->customer_id,
            ]);

            $isRenewal = $sub->renewed_from_id !== null;
            $this->recordHistory(
                $sub,
                $sub->customer_id,
                $actor?->id,
                $isRenewal ? 'renewed' : 'activated',
                $prevStatus,
                'active',
                "Activated via verified payment {$payment->payment_number}"
            );

            $this->notifyCustomer(
                $sub->customer_id,
                $isRenewal ? 'Subscription Renewed' : 'Premium Subscription Activated',
                "Your {$sub->plan?->name} subscription ({$sub->subscription_number}) is now active until {$endsAt->timezone('Asia/Kolkata')->format('d M Y')}.",
                $isRenewal ? "sub:{$sub->id}:renewed" : "sub:{$sub->id}:activated",
                $actor
            );

            return $sub->fresh('plan');
        });
    }

    public function markPaymentFailed(Payment $payment, ?User $actor = null, string $reason = 'Online payment failed'): void
    {
        if (! $payment->customer_subscription_id) {
            return;
        }

        DB::transaction(function () use ($payment, $actor, $reason): void {
            $sub = CustomerSubscription::query()
                ->with('plan')
                ->whereKey($payment->customer_subscription_id)
                ->lockForUpdate()
                ->first();

            if (! $sub || $sub->status !== 'pending') {
                return;
            }

            $sub->update(['status' => 'failed']);
            $this->recordHistory($sub, $sub->customer_id, $actor?->id, 'payment_failed', 'pending', 'failed', $reason);

            $this->notifyCustomer(
                $sub->customer_id,
                'Subscription Payment Failed',
                "Your payment for {$sub->plan?->name} ({$sub->subscription_number}) did not succeed. Your account remains on its current plan.",
                "sub:{$sub->id}:failed",
                $actor
            );
        });
    }

    public function manualActivate(User $customer, SubscriptionPlan $plan, User $admin, string $reason): CustomerSubscription
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['reason' => 'A mandatory reason is required for manual activation.']);
        }

        if (! $customer->hasRole('customer')) {
            throw ValidationException::withMessages(['customer_id' => 'Target user must be a customer.']);
        }

        return DB::transaction(function () use ($customer, $plan, $admin, $trimmed): CustomerSubscription {
            $previousActive = CustomerSubscription::query()
                ->where('customer_id', $customer->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            foreach ($previousActive as $prev) {
                $prev->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'Replaced by manual admin activation: '.$trimmed,
                ]);
                $this->recordHistory($prev, $customer->id, $admin->id, 'superseded', 'active', 'cancelled', $trimmed);
            }

            $startsAt = now();
            $endsAt = $plan->is_free_default ? null : $startsAt->copy()->addDays(max(1, (int) $plan->duration_days));

            $sub = CustomerSubscription::query()->create([
                'subscription_number' => $this->generateSubscriptionNumber(),
                'customer_id' => $customer->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'price_snapshot' => $plan->price,
                'billing_interval_snapshot' => $plan->billing_interval,
                'duration_days_snapshot' => $plan->duration_days,
                'priority_access_snapshot' => (bool) $plan->priority_access,
                'exclusive_offers_snapshot' => (bool) $plan->exclusive_offers,
                'special_support_snapshot' => (bool) $plan->special_support,
                'booking_priority_snapshot' => (bool) $plan->booking_priority,
                'activation_source' => 'manual_admin',
                'manual_reason' => $trimmed,
                'activated_by' => $admin->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);

            $this->recordHistory($sub, $customer->id, $admin->id, 'manual_activated', null, 'active', $trimmed);
            $this->activityLogger->log('subscription.manual_activated', "Manually activated {$plan->name} for {$customer->name}", $admin, $sub, newValues: ['reason' => $trimmed]);

            $this->notifyCustomer(
                $customer->id,
                'Subscription Activated',
                "An administrator activated your {$plan->name} subscription ({$sub->subscription_number}).",
                "sub:{$sub->id}:activated",
                $admin
            );

            return $sub->fresh(['plan', 'customer']);
        });
    }

    public function manualDeactivate(CustomerSubscription $subscription, User $admin, string $reason): CustomerSubscription
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['reason' => 'A mandatory reason is required for manual deactivation.']);
        }

        if ($subscription->status !== 'active') {
            throw ValidationException::withMessages(['subscription' => 'Only active subscriptions can be deactivated.']);
        }

        if ($subscription->billing_interval_snapshot === 'free') {
            throw ValidationException::withMessages(['subscription' => 'Default Free subscription cannot be deactivated.']);
        }

        return DB::transaction(function () use ($subscription, $admin, $trimmed): CustomerSubscription {
            $locked = CustomerSubscription::query()->with('plan')->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $trimmed,
            ]);

            $this->recordHistory($locked, $locked->customer_id, $admin->id, 'manual_deactivated', 'active', 'cancelled', $trimmed);
            $this->activityLogger->log('subscription.manual_deactivated', "Deactivated subscription {$locked->subscription_number}", $admin, $locked, newValues: ['reason' => $trimmed]);

            $this->ensureFreeSubscriptionForCustomer($locked->customer);

            $this->notifyCustomer(
                $locked->customer_id,
                'Subscription Cancelled',
                "Your {$locked->plan?->name} subscription ({$locked->subscription_number}) was cancelled. Your account has been moved to the Free plan.",
                "sub:{$locked->id}:cancelled",
                $admin
            );

            return $locked->fresh(['plan', 'customer']);
        });
    }

    public function cancelByCustomer(CustomerSubscription $subscription, User $customer, string $reason = 'Cancelled by customer'): CustomerSubscription
    {
        if ((int) $subscription->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages(['subscription' => 'Unauthorized subscription access.']);
        }

        if (! (bool) $this->getSettings()['allow_customer_cancellation']) {
            throw ValidationException::withMessages(['subscription' => 'Self-cancellation is currently disabled. Please contact support.']);
        }

        if ($subscription->status !== 'active' || $subscription->billing_interval_snapshot === 'free') {
            throw ValidationException::withMessages(['subscription' => 'Only active paid subscriptions can be cancelled.']);
        }

        $trimmed = trim($reason) !== '' ? trim($reason) : 'Cancelled by customer';

        return DB::transaction(function () use ($subscription, $customer, $trimmed): CustomerSubscription {
            $locked = CustomerSubscription::query()->with('plan')->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $trimmed,
            ]);

            $this->recordHistory($locked, $customer->id, $customer->id, 'customer_cancelled', 'active', 'cancelled', $trimmed);
            $this->ensureFreeSubscriptionForCustomer($customer);

            $this->notifyCustomer(
                $customer->id,
                'Subscription Cancelled',
                "Your {$locked->plan?->name} subscription ({$locked->subscription_number}) has been cancelled and you have been moved to the Free plan.",
                "sub:{$locked->id}:cancelled",
                $customer
            );

            return $locked->fresh('plan');
        });
    }

    /**
     * Scheduled expiry + upcoming expiry reminder processor (idempotent).
     *
     * @return array{expired: int, reminded: int}
     */
    public function processScheduledLifecycle(): array
    {
        $expiredCount = 0;
        $remindedCount = 0;

        $expiredCandidates = CustomerSubscription::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->pluck('id');

        foreach ($expiredCandidates as $id) {
            $sub = CustomerSubscription::query()->with(['plan', 'customer'])->find($id);
            if ($sub && $this->expireSingleSubscription($sub)) {
                $expiredCount++;
            }
        }

        $expiredPartnerCandidates = PartnerSubscription::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->pluck('id');

        foreach ($expiredPartnerCandidates as $id) {
            $pSub = PartnerSubscription::query()->with(['plan', 'partner'])->find($id);
            if ($pSub && $this->expireSinglePartnerSubscription($pSub)) {
                $expiredCount++;
            }
        }

        $reminderDays = max(1, (int) $this->getSettings()['expiry_reminder_days']);
        $windowEnd = now()->addDays($reminderDays);

        $expiringSoon = CustomerSubscription::query()
            ->with('plan')
            ->where('status', 'active')
            ->where('billing_interval_snapshot', '!=', 'free')
            ->whereNotNull('ends_at')
            ->where('ends_at', '>', now())
            ->where('ends_at', '<=', $windowEnd)
            ->whereNull('last_expiry_reminder_at')
            ->get();

        foreach ($expiringSoon as $sub) {
            $sub->update(['last_expiry_reminder_at' => now()]);
            $this->notifyCustomer(
                $sub->customer_id,
                'Subscription Expiring Soon',
                "Your {$sub->plan?->name} subscription ({$sub->subscription_number}) expires on {$sub->ends_at->timezone('Asia/Kolkata')->format('d M Y')}. Renew manually to retain Premium benefits.",
                "sub:{$sub->id}:expiring_soon"
            );
            $remindedCount++;
        }

        return ['expired' => $expiredCount, 'reminded' => $remindedCount];
    }

    public function expireSingleSubscription(CustomerSubscription $subscription): bool
    {
        return DB::transaction(function () use ($subscription): bool {
            $locked = CustomerSubscription::query()
                ->with(['plan', 'customer'])
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->status !== 'active' || $locked->ends_at === null || $locked->ends_at->gt(now())) {
                return false;
            }

            $locked->update([
                'status' => 'expired',
                'expired_at' => now(),
            ]);

            $this->recordHistory($locked, $locked->customer_id, null, 'expired', 'active', 'expired', 'Subscription expired after end date');

            if ($locked->customer) {
                $this->ensureFreeSubscriptionForCustomer($locked->customer);
            }

            $this->notifyCustomer(
                $locked->customer_id,
                'Subscription Expired',
                "Your {$locked->plan?->name} subscription ({$locked->subscription_number}) has expired. Your account has been downgraded to the Free plan.",
                "sub:{$locked->id}:expired"
            );

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateSubscriptions(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = CustomerSubscription::query()
            ->with(['customer:id,name,phone,email', 'plan:id,name,slug,billing_interval,price', 'activatedBy:id,name'])
            ->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('subscription_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        if (($status = trim((string) ($filters['status'] ?? ''))) !== '') {
            $query->where('status', $status);
        }

        if (! empty($filters['plan_id'])) {
            $query->where('plan_id', (int) $filters['plan_id']);
        }

        if (! empty($filters['expiring_soon'])) {
            $days = max(1, (int) $this->getSettings()['expiry_reminder_days']);
            $query->where('status', 'active')
                ->where('billing_interval_snapshot', '!=', 'free')
                ->whereNotNull('ends_at')
                ->whereBetween('ends_at', [now(), now()->addDays($days)]);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }

        return $query->paginate($perPage);
    }

    /**
     * @return array<string, mixed>
     */
    public function getAnalytics(): array
    {
        $days = max(1, (int) $this->getSettings()['expiry_reminder_days']);

        return [
            'total_plans' => SubscriptionPlan::query()->count(),
            'active_plans' => SubscriptionPlan::query()->where('is_active', true)->count(),
            'customer_plans' => SubscriptionPlan::query()->where('user_type', 'customer')->count(),
            'partner_plans' => SubscriptionPlan::query()->where('user_type', 'partner')->count(),
            'total_subscriptions' => CustomerSubscription::query()->count(),
            'active_premium' => CustomerSubscription::query()
                ->where('status', 'active')
                ->where('billing_interval_snapshot', '!=', 'free')
                ->count(),
            'active_partner_subscriptions' => PartnerSubscription::query()
                ->where('status', 'active')
                ->where(function ($q): void {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
                })
                ->count(),
            'expiring_soon' => CustomerSubscription::query()
                ->where('status', 'active')
                ->where('billing_interval_snapshot', '!=', 'free')
                ->whereNotNull('ends_at')
                ->whereBetween('ends_at', [now(), now()->addDays($days)])
                ->count(),
            'partner_expiring_soon' => PartnerSubscription::query()
                ->where('status', 'active')
                ->whereNotNull('ends_at')
                ->whereBetween('ends_at', [now(), now()->addDays($days)])
                ->count(),
            'expired_count' => CustomerSubscription::query()->where('status', 'expired')->count(),
            'partner_expired_count' => PartnerSubscription::query()->where('status', 'expired')->count(),
            'subscription_revenue' => (float) Payment::query()
                ->where('payment_purpose', 'subscription')
                ->where('status', PaymentStatus::Paid->value)
                ->sum('amount'),
            'customer_subscription_revenue' => (float) Payment::query()
                ->where('payment_purpose', 'subscription')
                ->whereNotNull('customer_subscription_id')
                ->where('status', PaymentStatus::Paid->value)
                ->sum('amount'),
            'partner_subscription_revenue' => (float) Payment::query()
                ->where('payment_purpose', 'subscription')
                ->whereNotNull('partner_subscription_id')
                ->where('status', PaymentStatus::Paid->value)
                ->sum('amount'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        $rows = SystemSetting::query()
            ->where('group', 'subscriptions')
            ->pluck('value', 'key');

        return [
            'enabled' => array_key_exists('subscriptions.enabled', $rows->all())
                ? filter_var($rows['subscriptions.enabled'], FILTER_VALIDATE_BOOLEAN)
                : true,
            'expiry_reminder_days' => array_key_exists('subscriptions.expiry_reminder_days', $rows->all())
                ? max(1, (int) $rows['subscriptions.expiry_reminder_days'])
                : 3,
            'allow_customer_cancellation' => array_key_exists('subscriptions.allow_customer_cancellation', $rows->all())
                ? filter_var($rows['subscriptions.allow_customer_cancellation'], FILTER_VALIDATE_BOOLEAN)
                : true,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(array $data, User $actor): void
    {
        $pairs = [
            'subscriptions.enabled' => ((bool) ($data['enabled'] ?? true)) ? '1' : '0',
            'subscriptions.expiry_reminder_days' => (string) max(1, min(30, (int) ($data['expiry_reminder_days'] ?? 3))),
            'subscriptions.allow_customer_cancellation' => ((bool) ($data['allow_customer_cancellation'] ?? true)) ? '1' : '0',
        ];

        foreach ($pairs as $key => $value) {
            SystemSetting::query()->updateOrCreate(
                ['group' => 'subscriptions', 'key' => $key],
                ['value' => $value, 'is_public' => false]
            );
        }

        $this->activityLogger->log('subscription_settings.updated', 'Updated subscription settings', $actor);
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    protected function recordHistory(
        CustomerSubscription $subscription,
        int $customerId,
        ?int $actorId,
        string $action,
        ?string $fromStatus,
        string $toStatus,
        ?string $reason = null,
        ?array $metadata = null
    ): void {
        SubscriptionHistory::query()->create([
            'customer_subscription_id' => $subscription->id,
            'customer_id' => $customerId,
            'actor_id' => $actorId,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    protected function notifyCustomer(int $customerId, string $title, string $message, string $idempotencyKey, ?User $actor = null): void
    {
        $sender = $actor
            ?? User::query()->role(['super_admin', 'admin'])->first()
            ?? User::query()->findOrFail($customerId);

        $this->notificationService->sendToRecipients(
            recipientIds: [$customerId],
            payload: [
                'title' => $title,
                'message' => $message,
                'channel' => 'in_app',
                'notification_type' => 'general',
                'idempotency_key' => $idempotencyKey,
            ],
            sender: $sender
        );
    }

    protected function generateSubscriptionNumber(): string
    {
        do {
            $number = 'SUB-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (CustomerSubscription::query()->where('subscription_number', $number)->exists());

        return $number;
    }

    protected function generatePartnerSubscriptionNumber(): string
    {
        do {
            $number = 'PSUB-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (PartnerSubscription::query()->where('subscription_number', $number)->exists());

        return $number;
    }

    public function getPartnerPlans()
    {
        return SubscriptionPlan::query()
            ->forPartner()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
    }

    public function getCurrentPartnerSubscription(User $partner): ?PartnerSubscription
    {
        $active = PartnerSubscription::query()
            ->with('plan')
            ->where('partner_id', $partner->id)
            ->where('status', 'active')
            ->latest('ends_at')
            ->latest('id')
            ->first();

        if ($active && $active->ends_at !== null && $active->ends_at->isPast()) {
            $this->expireSinglePartnerSubscription($active);
            $active = null;
        }

        return $active;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function initiatePartnerPurchase(User $partner, SubscriptionPlan $plan, array $context = [], ?PartnerSubscription $renewedFrom = null): array
    {
        if (! (bool) $this->getSettings()['enabled']) {
            throw ValidationException::withMessages(['subscription' => 'Subscriptions are currently disabled by administrator.']);
        }

        if (! $plan->is_active || $plan->user_type !== 'partner') {
            throw ValidationException::withMessages(['plan_id' => 'Selected subscription plan is not available for partners.']);
        }

        if ($plan->is_free_default || (float) $plan->price <= 0) {
            return [
                'subscription' => $this->activateFreePartnerPlan($partner, $plan, $renewedFrom),
                'payment' => null,
                'checkout' => null,
            ];
        }

        $subscription = DB::transaction(function () use ($partner, $plan, $renewedFrom): PartnerSubscription {
            return PartnerSubscription::query()->create([
                'subscription_number' => $this->generatePartnerSubscriptionNumber(),
                'partner_id' => $partner->id,
                'plan_id' => $plan->id,
                'status' => 'pending',
                'price_snapshot' => $plan->price,
                'billing_interval_snapshot' => $plan->billing_interval,
                'duration_days_snapshot' => $plan->duration_days,
                'featured_badge_snapshot' => (bool) $plan->featured_badge,
                'premium_badge_snapshot' => (bool) $plan->premium_badge,
                'profile_visibility_boost_snapshot' => (bool) $plan->profile_visibility_boost,
                'search_priority_snapshot' => (bool) $plan->search_priority,
                'booking_priority_snapshot' => (bool) $plan->booking_priority,
                'activation_source' => $renewedFrom ? 'manual_renewal' : 'online_payment',
                'renewed_from_id' => $renewedFrom?->id,
            ]);
        });

        try {
            $result = app(OnlinePaymentService::class)->initiatePartnerSubscriptionPayment($subscription, $partner, $context);
        } catch (\Throwable $e) {
            $subscription->update(['status' => 'failed', 'metadata' => ['failure_reason' => $e->getMessage()]]);
            throw $e;
        }

        return [
            'subscription' => $subscription->fresh('plan'),
            'payment' => $result['payment'],
            'checkout' => $result['checkout'],
        ];
    }

    protected function activateFreePartnerPlan(User $partner, SubscriptionPlan $plan, ?PartnerSubscription $renewedFrom = null): PartnerSubscription
    {
        return DB::transaction(function () use ($partner, $plan, $renewedFrom): PartnerSubscription {
            PartnerSubscription::query()
                ->where('partner_id', $partner->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'expired',
                    'expired_at' => now(),
                ]);

            $startsAt = now();
            $endsAt = $startsAt->copy()->addDays(max(1, (int) $plan->duration_days));

            $sub = PartnerSubscription::query()->create([
                'subscription_number' => $this->generatePartnerSubscriptionNumber(),
                'partner_id' => $partner->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'price_snapshot' => 0,
                'billing_interval_snapshot' => $plan->billing_interval,
                'duration_days_snapshot' => $plan->duration_days,
                'featured_badge_snapshot' => (bool) $plan->featured_badge,
                'premium_badge_snapshot' => (bool) $plan->premium_badge,
                'profile_visibility_boost_snapshot' => (bool) $plan->profile_visibility_boost,
                'search_priority_snapshot' => (bool) $plan->search_priority,
                'booking_priority_snapshot' => (bool) $plan->booking_priority,
                'activation_source' => 'free_plan',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'renewed_from_id' => $renewedFrom?->id,
            ]);

            $this->activityLogger->log('partner_subscription.activated', "Partner #{$partner->id} activated free plan '{$plan->name}'", $partner, $sub);

            return $sub->fresh('plan');
        });
    }

    public function activatePartnerFromPayment(Payment $payment, ?User $actor = null): PartnerSubscription
    {
        return DB::transaction(function () use ($payment, $actor): PartnerSubscription {
            $lockedSub = PartnerSubscription::query()
                ->with('plan')
                ->whereKey($payment->partner_subscription_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSub->status === 'active') {
                return $lockedSub;
            }

            $existingActive = PartnerSubscription::query()
                ->where('partner_id', $lockedSub->partner_id)
                ->where('status', 'active')
                ->whereKeyNot($lockedSub->id)
                ->lockForUpdate()
                ->orderByDesc('ends_at')
                ->get();

            $now = now();
            $startsAt = $now;

            foreach ($existingActive as $active) {
                if ($active->ends_at !== null && $active->ends_at->isFuture()) {
                    if ($active->ends_at->greaterThan($startsAt)) {
                        $startsAt = $active->ends_at->copy();
                    }
                    $active->update([
                        'status' => 'expired',
                        'expired_at' => $now,
                    ]);
                } else {
                    $active->update([
                        'status' => 'expired',
                        'expired_at' => $now,
                    ]);
                }
            }

            $endsAt = $startsAt->copy()->addDays(max(1, (int) $lockedSub->duration_days_snapshot));

            $lockedSub->update([
                'status' => 'active',
                'starts_at' => $now,
                'ends_at' => $endsAt,
                'activated_by' => $actor?->id ?? $lockedSub->partner_id,
            ]);

            $this->notifyCustomer(
                $lockedSub->partner_id,
                'Partner Subscription Activated',
                "Your {$lockedSub->plan?->name} partner plan ({$lockedSub->subscription_number}) is active until {$endsAt->timezone('Asia/Kolkata')->format('d M Y')}.",
                "psub:{$lockedSub->id}:activated",
                $actor
            );

            $this->activityLogger->log('partner_subscription.activated', "Activated partner subscription {$lockedSub->subscription_number}", $actor, $lockedSub);

            return $lockedSub->fresh(['plan', 'partner']);
        });
    }

    public function markPartnerPaymentFailed(Payment $payment, ?User $actor = null, string $reason = 'Online payment failed'): void
    {
        if (! $payment->partner_subscription_id) {
            return;
        }

        $sub = PartnerSubscription::query()->find($payment->partner_subscription_id);
        if (! $sub || $sub->status !== 'pending') {
            return;
        }

        $sub->update([
            'status' => 'failed',
            'metadata' => array_merge($sub->metadata ?? [], ['failure_reason' => $reason]),
        ]);

        $this->activityLogger->log('partner_subscription.payment_failed', "Partner subscription {$sub->subscription_number} payment failed: {$reason}", $actor, $sub);
    }

    public function manualActivatePartner(User $partner, SubscriptionPlan $plan, User $admin, string $reason): PartnerSubscription
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Manual activation reason is required.']);
        }

        if ($plan->user_type !== 'partner') {
            throw ValidationException::withMessages(['plan_id' => 'Selected plan must be a Partner plan.']);
        }

        return DB::transaction(function () use ($partner, $plan, $admin, $reason): PartnerSubscription {
            PartnerSubscription::query()
                ->where('partner_id', $partner->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'expired',
                    'expired_at' => now(),
                ]);

            $startsAt = now();
            $endsAt = $startsAt->copy()->addDays(max(1, (int) $plan->duration_days));

            $sub = PartnerSubscription::query()->create([
                'subscription_number' => $this->generatePartnerSubscriptionNumber(),
                'partner_id' => $partner->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'price_snapshot' => $plan->price,
                'billing_interval_snapshot' => $plan->billing_interval,
                'duration_days_snapshot' => $plan->duration_days,
                'featured_badge_snapshot' => (bool) $plan->featured_badge,
                'premium_badge_snapshot' => (bool) $plan->premium_badge,
                'profile_visibility_boost_snapshot' => (bool) $plan->profile_visibility_boost,
                'search_priority_snapshot' => (bool) $plan->search_priority,
                'booking_priority_snapshot' => (bool) $plan->booking_priority,
                'activation_source' => 'admin_manual',
                'manual_reason' => $reason,
                'activated_by' => $admin->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);

            $this->notifyCustomer(
                $partner->id,
                'Partner Subscription Activated by Admin',
                "Admin activated {$plan->name} ({$sub->subscription_number}) for your partner account until {$endsAt->timezone('Asia/Kolkata')->format('d M Y')}.",
                "psub:{$sub->id}:manual_activate",
                $admin
            );

            $this->activityLogger->log('partner_subscription.manual_activated', "Manually activated {$plan->name} for partner #{$partner->id}", $admin, $sub, ['reason' => $reason]);

            return $sub->fresh(['plan', 'partner']);
        });
    }

    public function manualDeactivatePartner(PartnerSubscription $subscription, User $admin, string $reason): PartnerSubscription
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Deactivation reason is required.']);
        }

        return DB::transaction(function () use ($subscription, $admin, $reason): PartnerSubscription {
            $locked = PartnerSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['subscription' => 'Only active partner subscriptions can be deactivated.']);
            }

            $locked->update([
                'status' => 'cancelled',
                'deactivated_by' => $admin->id,
                'deactivated_at' => now(),
                'deactivation_reason' => $reason,
            ]);

            $this->notifyCustomer(
                $locked->partner_id,
                'Partner Subscription Deactivated',
                "Your partner subscription ({$locked->subscription_number}) was deactivated by Admin. Reason: {$reason}",
                "psub:{$locked->id}:manual_deactivate",
                $admin
            );

            $this->activityLogger->log('partner_subscription.manual_deactivated', "Manually deactivated partner subscription {$locked->subscription_number}", $admin, $locked, ['reason' => $reason]);

            return $locked->fresh(['plan', 'partner']);
        });
    }

    public function expireSinglePartnerSubscription(PartnerSubscription $subscription): bool
    {
        return DB::transaction(function () use ($subscription): bool {
            $locked = PartnerSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                return false;
            }

            $locked->update([
                'status' => 'expired',
                'expired_at' => now(),
            ]);

            $this->notifyCustomer(
                $locked->partner_id,
                'Partner Subscription Expired',
                "Your partner subscription ({$locked->subscription_number}) has expired. Renew your plan to keep Featured/Premium benefits.",
                "psub:{$locked->id}:expired"
            );

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePartnerSubscriptions(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = PartnerSubscription::query()
            ->with(['partner:id,name,phone,email', 'plan:id,name,slug,billing_interval,price,duration_days', 'activatedBy:id,name'])
            ->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('subscription_number', 'like', "%{$search}%")
                    ->orWhereHas('partner', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        if (($status = trim((string) ($filters['status'] ?? ''))) !== '') {
            $query->where('status', $status);
        }

        if (! empty($filters['plan_id'])) {
            $query->where('plan_id', (int) $filters['plan_id']);
        }

        if (! empty($filters['expiring_soon'])) {
            $days = max(1, (int) $this->getSettings()['expiry_reminder_days']);
            $query->where('status', 'active')
                ->whereNotNull('ends_at')
                ->whereBetween('ends_at', [now(), now()->addDays($days)]);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }

        return $query->paginate($perPage);
    }
}
