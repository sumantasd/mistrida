<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSubscriptionController extends Controller
{
    public function plans(Request $request, SubscriptionService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subscription plans retrieved.',
            'data' => $service->paginatePlans($request->only(['search', 'billing_interval', 'status'])),
        ]);
    }

    public function showPlan(int $planId): JsonResponse
    {
        $plan = SubscriptionPlan::query()->withCount('subscriptions')->findOrFail($planId);

        return response()->json([
            'success' => true,
            'message' => 'Subscription plan retrieved.',
            'data' => $plan,
        ]);
    }

    public function storePlan(Request $request, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'billing_interval' => ['required', 'in:free,monthly,quarterly,yearly'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'benefits' => ['nullable'],
            'priority_access' => ['sometimes', 'boolean'],
            'exclusive_offers' => ['sometimes', 'boolean'],
            'special_support' => ['sometimes', 'boolean'],
            'booking_priority' => ['sometimes', 'boolean'],
            'is_free_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Subscription plan created.',
            'data' => $service->savePlan($validated, $request->user()),
        ], 201);
    }

    public function updatePlan(Request $request, int $planId, SubscriptionService $service): JsonResponse
    {
        $plan = SubscriptionPlan::query()->findOrFail($planId);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'billing_interval' => ['required', 'in:free,monthly,quarterly,yearly'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'benefits' => ['nullable'],
            'priority_access' => ['sometimes', 'boolean'],
            'exclusive_offers' => ['sometimes', 'boolean'],
            'special_support' => ['sometimes', 'boolean'],
            'booking_priority' => ['sometimes', 'boolean'],
            'is_free_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Subscription plan updated.',
            'data' => $service->savePlan($validated, $request->user(), $plan),
        ]);
    }

    public function togglePlan(Request $request, int $planId, SubscriptionService $service): JsonResponse
    {
        $plan = SubscriptionPlan::query()->findOrFail($planId);

        return response()->json([
            'success' => true,
            'message' => 'Subscription plan status updated.',
            'data' => $service->togglePlanStatus($plan, $request->user()),
        ]);
    }

    public function destroyPlan(Request $request, int $planId, SubscriptionService $service): JsonResponse
    {
        $plan = SubscriptionPlan::query()->findOrFail($planId);
        $service->deletePlan($plan, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Subscription plan deleted.',
        ]);
    }

    public function subscriptions(Request $request, SubscriptionService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subscriptions retrieved.',
            'data' => $service->paginateSubscriptions($request->only(['search', 'status', 'plan_id', 'expiring_soon', 'date_from', 'date_to'])),
        ]);
    }

    public function showSubscription(int $subscriptionId): JsonResponse
    {
        $sub = CustomerSubscription::query()
            ->with(['customer:id,name,phone,email', 'plan', 'activatedBy:id,name', 'payments.transactions', 'histories.actor:id,name'])
            ->findOrFail($subscriptionId);

        return response()->json([
            'success' => true,
            'message' => 'Subscription details retrieved.',
            'data' => $sub,
        ]);
    }

    public function manualActivate(Request $request, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:users,id'],
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $customer = User::query()->findOrFail((int) $validated['customer_id']);
        $plan = SubscriptionPlan::query()->findOrFail((int) $validated['plan_id']);

        $sub = $service->manualActivate($customer, $plan, $request->user(), $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Subscription manually activated.',
            'data' => $sub,
        ], 201);
    }

    public function manualDeactivate(Request $request, int $subscriptionId, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $sub = CustomerSubscription::query()->findOrFail($subscriptionId);
        $updated = $service->manualDeactivate($sub, $request->user(), $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Subscription manually deactivated.',
            'data' => $updated,
        ]);
    }

    public function payments(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->where('payment_purpose', 'subscription')
            ->with(['customer:id,name,phone', 'customerSubscription.plan:id,name,billing_interval'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->query('status')))
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'message' => 'Subscription payments retrieved.',
            'data' => $payments,
        ]);
    }

    public function analytics(SubscriptionService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subscription analytics retrieved.',
            'data' => $service->getAnalytics(),
        ]);
    }

    public function settings(SubscriptionService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subscription settings retrieved.',
            'data' => $service->getSettings(),
        ]);
    }

    public function updateSettings(Request $request, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'expiry_reminder_days' => ['required', 'integer', 'min:1', 'max:30'],
            'allow_customer_cancellation' => ['required', 'boolean'],
        ]);

        $service->saveSettings($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Subscription settings updated.',
            'data' => $service->getSettings(),
        ]);
    }
}
