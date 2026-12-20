<?php

namespace App\Http\Controllers\Api\V1\Mistri;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\Payment;
use App\Services\Finance\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MistriFinanceController extends Controller
{
    public function summary(Request $request, FinanceService $financeService): JsonResponse
    {
        $settings = $financeService->getFinanceSettings();

        return response()->json([
            'success' => true,
            'message' => 'Mistri earnings summary retrieved.',
            'data' => [
                'balance' => $financeService->getMistriBalanceSummary($request->user()->id),
                'currency' => $settings['currency'],
                'minimum_payout_amount' => $settings['minimum_payout_amount'],
                'payout_schedule_note' => $settings['payout_schedule_note'],
            ],
        ]);
    }

    public function earnings(Request $request): JsonResponse
    {
        $earnings = MistriEarning::query()
            ->where('mistri_id', $request->user()->id)
            ->with(['booking:id,booking_number,service_name_snapshot,scheduled_date,status', 'payment:id,payment_number,payment_method,status,paid_at'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Mistri earnings retrieved.',
            'data' => $earnings,
        ]);
    }

    public function payouts(Request $request): JsonResponse
    {
        $payouts = MistriPayout::query()
            ->where('mistri_id', $request->user()->id)
            ->with('transactions')
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Mistri payouts retrieved.',
            'data' => $payouts,
        ]);
    }

    public function requestPayout(Request $request, FinanceService $financeService): JsonResponse
    {
        $balance = $financeService->getMistriBalanceSummary($request->user()->id);
        if (($balance['available_balance'] ?? 0) <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Payout requests are disabled for direct Cash/UPI customer collections.',
            ], 422);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payout_method' => ['required', 'in:bank_transfer,upi'],
            'account_identifier' => ['required', 'string', 'min:4', 'max:100'],
        ]);

        $payout = $financeService->requestPayout(
            mistri: $request->user(),
            amount: (float) $validated['amount'],
            payoutMethod: $validated['payout_method'],
            accountIdentifier: $validated['account_identifier'],
            actor: $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Payout request submitted for admin review.',
            'data' => $payout,
        ], 201);
    }

    public function bookingPayment(Request $request, int $bookingId): JsonResponse
    {
        $booking = Booking::query()->findOrFail($bookingId);
        abort_unless((int) $booking->mistri_id === (int) $request->user()->id, 403, 'Unauthorized booking access.');

        $payment = Payment::query()
            ->where('booking_id', $booking->id)
            ->with(['earning'])
            ->latest('id')
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Booking payment status retrieved.',
            'data' => [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'estimated_total' => (string) $booking->estimated_total_snapshot,
                'payment' => $payment,
            ],
        ]);
    }
}
