<?php

namespace App\Http\Controllers\Api\V1\Mistri;

use App\Http\Controllers\Controller;
use App\Models\PartnerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Services\Admin\SubscriptionService;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MistriSubscriptionController extends Controller
{
    public function plans(SubscriptionService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Partner subscription plans retrieved.',
            'data' => $service->getPartnerPlans(),
        ]);
    }

    public function current(Request $request, SubscriptionService $service): JsonResponse
    {
        $sub = $service->getCurrentPartnerSubscription($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Current partner subscription retrieved.',
            'data' => $sub ? [
                'id' => $sub->id,
                'subscription_number' => $sub->subscription_number,
                'status' => $sub->status,
                'plan' => $sub->plan,
                'starts_at' => $sub->starts_at?->toIso8601String(),
                'ends_at' => $sub->ends_at?->toIso8601String(),
                'remaining_days' => $sub->remainingDays(),
                'badges' => [
                    'featured_badge' => (bool) $sub->featured_badge_snapshot,
                    'premium_badge' => (bool) $sub->premium_badge_snapshot,
                    'profile_visibility_boost' => (bool) $sub->profile_visibility_boost_snapshot,
                    'search_priority' => (bool) $sub->search_priority_snapshot,
                ],
            ] : null,
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $history = PartnerSubscription::query()
            ->with('plan:id,name,slug,duration_days,price')
            ->where('partner_id', $request->user()->id)
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Partner subscription history retrieved.',
            'data' => $history,
        ]);
    }

    public function purchase(Request $request, SubscriptionService $service): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'return_url' => ['nullable', 'url'],
        ]);

        $plan = SubscriptionPlan::query()->forPartner()->findOrFail((int) $validated['plan_id']);
        $result = $service->initiatePartnerPurchase($request->user(), $plan, [
            'channel' => 'api',
            'return_url' => $validated['return_url'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => $result['payment'] === null ? 'Partner subscription activated.' : 'Partner subscription payment initiated.',
            'data' => [
                'subscription' => $result['subscription'],
                'payment' => $result['payment'],
                'checkout' => $result['checkout'],
            ],
        ], 201);
    }

    public function verifyPayment(Request $request, int $paymentId, OnlinePaymentService $paymentService): JsonResponse
    {
        $payment = Payment::query()
            ->where('mistri_id', $request->user()->id)
            ->whereNotNull('partner_subscription_id')
            ->findOrFail($paymentId);

        $verified = $paymentService->syncPaymentStatus($payment, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Partner subscription payment verified.',
            'data' => $verified,
        ]);
    }
}
