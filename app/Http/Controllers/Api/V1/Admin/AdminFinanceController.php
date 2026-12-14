<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CommissionRule;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Finance\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminFinanceController extends Controller
{
    public function payments(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->with([
                'booking:id,booking_number,service_name_snapshot,status',
                'customer:id,name,phone',
                'mistri:id,name,phone',
            ])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', (string) $request->query('payment_method'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', "%{$search}%"));
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'Payments retrieved.',
            'data' => $query->paginate(20),
        ]);
    }

    public function showPayment(int $paymentId): JsonResponse
    {
        $payment = Payment::query()
            ->with(['booking', 'customer:id,name,phone,email', 'mistri:id,name,phone', 'confirmedBy:id,name', 'transactions.actor:id,name', 'earning', 'refunds'])
            ->findOrFail($paymentId);

        return response()->json([
            'success' => true,
            'message' => 'Payment details retrieved.',
            'data' => $payment,
        ]);
    }

    public function createPayment(Request $request, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
            'payment_method' => ['required', 'in:cash_on_service,online_gateway'],
            'reference_number' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $booking = Booking::query()->findOrFail((int) $validated['booking_id']);
        $payment = $financeService->createPaymentRecord(
            booking: $booking,
            method: PaymentMethod::from($validated['payment_method']),
            actor: $request->user(),
            reference: $validated['reference_number'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Payment record created.',
            'data' => $payment,
        ], 201);
    }

    public function confirmCashOnService(Request $request, int $paymentId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'reference_number' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = Payment::query()->findOrFail($paymentId);
        $confirmed = $financeService->confirmCashOnService(
            payment: $payment,
            actor: $request->user(),
            reference: $validated['reference_number'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Cash on Service payment confirmed.',
            'data' => $confirmed,
        ]);
    }

    public function markFailed(Request $request, int $paymentId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = Payment::query()->findOrFail($paymentId);
        $updated = $financeService->markPaymentFailed($payment, $request->user(), $validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Payment marked as failed.',
            'data' => $updated,
        ]);
    }

    public function cancelPayment(Request $request, int $paymentId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = Payment::query()->findOrFail($paymentId);
        $updated = $financeService->cancelPayment($payment, $request->user(), $validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Payment cancelled.',
            'data' => $updated,
        ]);
    }

    public function commissions(): JsonResponse
    {
        $rules = CommissionRule::query()
            ->with(['category:id,name', 'service:id,name', 'creator:id,name'])
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'message' => 'Commission rules retrieved.',
            'data' => $rules,
        ]);
    }

    public function storeCommission(Request $request, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'commission_type' => ['required', 'in:percentage,fixed'],
            'commission_value' => ['required', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'effective_from' => ['nullable', 'date'],
        ]);

        $rule = $financeService->saveCommissionRule($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Commission rule saved.',
            'data' => $rule,
        ], 201);
    }

    public function earnings(Request $request): JsonResponse
    {
        $query = MistriEarning::query()
            ->with(['booking:id,booking_number,service_name_snapshot', 'mistri:id,name,phone', 'payment:id,payment_number,status'])
            ->latest('id');

        if ($request->filled('mistri_id')) {
            $query->where('mistri_id', (int) $request->query('mistri_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Mistri earnings retrieved.',
            'data' => $query->paginate(20),
        ]);
    }

    public function payouts(Request $request): JsonResponse
    {
        $query = MistriPayout::query()
            ->with(['mistri:id,name,phone', 'reviewer:id,name', 'processor:id,name', 'transactions'])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('mistri_id')) {
            $query->where('mistri_id', (int) $request->query('mistri_id'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Mistri payouts retrieved.',
            'data' => $query->paginate(20),
        ]);
    }

    public function reviewPayout(Request $request, int $payoutId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ]);

        $payout = MistriPayout::query()->findOrFail($payoutId);
        $updated = $financeService->reviewPayout($payout, $request->user(), $validated['decision'], $validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Payout {$updated->status}.",
            'data' => $updated,
        ]);
    }

    public function processPayout(Request $request, int $payoutId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'manual_reference' => ['required', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $payout = MistriPayout::query()->findOrFail($payoutId);
        $updated = $financeService->processPayout($payout, $request->user(), $validated['manual_reference'], $validated['remarks'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Payout marked as processed.',
            'data' => $updated,
        ]);
    }

    public function refunds(Request $request): JsonResponse
    {
        $query = Refund::query()
            ->with(['payment:id,payment_number,amount,refunded_amount,status', 'booking:id,booking_number', 'requester:id,name'])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Refunds retrieved.',
            'data' => $query->paginate(20),
        ]);
    }

    public function requestRefund(Request $request, int $paymentId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $payment = Payment::query()->findOrFail($paymentId);
        $refund = $financeService->requestRefund($payment, $request->user(), (float) $validated['amount'], $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Refund requested.',
            'data' => $refund,
        ], 201);
    }

    public function reviewRefund(Request $request, int $refundId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ]);

        $refund = Refund::query()->findOrFail($refundId);
        $updated = $financeService->reviewRefund($refund, $request->user(), $validated['decision'], $validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Refund {$updated->status}.",
            'data' => $updated,
        ]);
    }

    public function processRefund(Request $request, int $refundId, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'manual_reference' => ['required', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $refund = Refund::query()->findOrFail($refundId);
        $updated = $financeService->processRefund($refund, $request->user(), $validated['manual_reference'], $validated['remarks'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Refund processed.',
            'data' => $updated,
        ]);
    }

    public function reports(Request $request, FinanceService $financeService): JsonResponse
    {
        $summary = $financeService->getReportSummary(
            fromDate: $request->query('from') ? (string) $request->query('from') : null,
            toDate: $request->query('to') ? (string) $request->query('to') : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Financial report summary retrieved.',
            'data' => $summary,
        ]);
    }

    public function gateway(FinanceService $financeService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Payment gateway configuration retrieved.',
            'data' => $financeService->getGatewayConfig('razorpay'),
        ]);
    }

    public function updateGateway(Request $request, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:test,live'],
            'is_enabled' => ['required', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'key_id' => ['nullable', 'string', 'max:150'],
            'key_secret' => ['nullable', 'string', 'max:200'],
            'webhook_secret' => ['nullable', 'string', 'max:200'],
        ]);

        $config = $financeService->updateGatewayConfig('razorpay', $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Payment gateway configuration updated.',
            'data' => $config,
        ]);
    }

    public function settings(FinanceService $financeService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Financial settings retrieved.',
            'data' => $financeService->getFinanceSettings(),
        ]);
    }

    public function updateSettings(Request $request, FinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'currency' => ['required', 'string', 'size:3'],
            'cash_on_service_enabled' => ['required', 'boolean'],
            'online_gateway_enabled' => ['required', 'boolean'],
            'minimum_payout_amount' => ['required', 'numeric', 'min:0'],
            'payout_schedule_note' => ['required', 'string', 'max:500'],
            'refund_window_days' => ['required', 'integer', 'min:0', 'max:365'],
        ]);

        $settings = $financeService->updateFinanceSettings($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Financial settings updated.',
            'data' => $settings,
        ]);
    }
}
