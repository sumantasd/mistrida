<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Services\Admin\SubscriptionService;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerSubscriptionController extends Controller
{
    public function plans(): JsonResponse
    {
        $plans = SubscriptionPlan::query()
            ->forCustomer()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get([
                'id',
                'name',
                'slug',
                'description',
                'billing_interval',
                'price',
                'duration_days',
                'benefits',
                'priority_access',
                'exclusive_offers',
                'special_support',
                'booking_priority',
                'is_free_default',
                'display_order',
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Subscription plans retrieved.',
            'data' => $plans,
        ]);
    }

    public function current(Request $request, SubscriptionService $service): JsonResponse
    {
        $sub = $service->getCurrentSubscription($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Current subscription retrieved.',
            'data' => $sub->load(['plan', 'payments']),
        ]);
    }

    public function benefits(Request $request, SubscriptionService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subscription benefits retrieved.',
            'data' => $service->getCustomerBenefits($request->user()),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $subscriptions = CustomerSubscription::query()
            ->where('customer_id', $request->user()->id)
            ->with(['plan:id,name,slug,billing_interval,price', 'histories'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Subscription history retrieved.',
            'data' => $subscriptions,
        ]);
    }

    public function purchase(Request $request, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'return_url' => ['nullable', 'url', 'max:500'],
        ]);

        $plan = SubscriptionPlan::query()->findOrFail((int) $validated['plan_id']);
        $result = $service->initiatePurchase(
            $request->user(),
            $plan,
            array_filter(['return_url' => $validated['return_url'] ?? null])
        );

        return response()->json([
            'success' => true,
            'message' => 'Subscription payment initiated.',
            'data' => $result,
        ], 201);
    }

    public function renew(Request $request, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'return_url' => ['nullable', 'url', 'max:500'],
        ]);

        $current = $service->getCurrentSubscription($request->user());
        $plan = ! empty($validated['plan_id'])
            ? SubscriptionPlan::query()->findOrFail((int) $validated['plan_id'])
            : $current->plan;

        if (! $plan) {
            abort(422, 'No valid subscription plan selected for renewal.');
        }

        $result = $service->initiatePurchase(
            $request->user(),
            $plan,
            array_filter(['return_url' => $validated['return_url'] ?? null]),
            $current
        );

        return response()->json([
            'success' => true,
            'message' => 'Manual subscription renewal payment initiated.',
            'data' => $result,
        ], 201);
    }

    public function verifyPayment(Request $request, int $paymentId, OnlinePaymentService $onlinePaymentService): JsonResponse
    {
        $payment = Payment::query()
            ->where('payment_purpose', 'subscription')
            ->findOrFail($paymentId);

        if ((int) $payment->customer_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized subscription payment access.');
        }

        $updated = $onlinePaymentService->verifyClientCallback($payment, $request->user(), $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Subscription payment verification processed.',
            'data' => $updated->fresh('customerSubscription.plan'),
        ]);
    }

    public function cancel(Request $request, int $subscriptionId, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $sub = CustomerSubscription::query()->findOrFail($subscriptionId);
        if ((int) $sub->customer_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized subscription access.');
        }

        $cancelled = $service->cancelByCustomer($sub, $request->user(), (string) ($validated['reason'] ?? 'Cancelled by customer'));

        return response()->json([
            'success' => true,
            'message' => 'Subscription cancelled and account moved to Free plan.',
            'data' => $cancelled,
        ]);
    }
}
