<?php

namespace App\Services\Finance;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\CommissionRule;
use App\Models\IntegrationSetting;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\PayoutTransaction;
use App\Models\Refund;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinanceService
{
    public const DEFAULT_FINANCE_SETTINGS = [
        'currency' => 'INR',
        'cash_on_service_enabled' => true,
        'online_gateway_enabled' => false,
        'minimum_payout_amount' => 100.00,
        'payout_schedule_note' => 'Manual review & settlement within 2-3 business days.',
        'refund_window_days' => 7,
    ];

    public function __construct(
        protected ActivityLogger $activityLogger
    ) {}

    /**
     * Retrieve configurable finance settings from system_settings.
     *
     * @return array<string, mixed>
     */
    public function getFinanceSettings(): array
    {
        $rows = SystemSetting::query()
            ->where('group', 'finance')
            ->pluck('value', 'key')
            ->all();

        return [
            'currency' => (string) ($rows['currency'] ?? self::DEFAULT_FINANCE_SETTINGS['currency']),
            'cash_on_service_enabled' => isset($rows['cash_on_service_enabled'])
                ? filter_var($rows['cash_on_service_enabled'], FILTER_VALIDATE_BOOLEAN)
                : self::DEFAULT_FINANCE_SETTINGS['cash_on_service_enabled'],
            'online_gateway_enabled' => isset($rows['online_gateway_enabled'])
                ? filter_var($rows['online_gateway_enabled'], FILTER_VALIDATE_BOOLEAN)
                : self::DEFAULT_FINANCE_SETTINGS['online_gateway_enabled'],
            'minimum_payout_amount' => isset($rows['minimum_payout_amount'])
                ? (float) $rows['minimum_payout_amount']
                : self::DEFAULT_FINANCE_SETTINGS['minimum_payout_amount'],
            'payout_schedule_note' => (string) ($rows['payout_schedule_note'] ?? self::DEFAULT_FINANCE_SETTINGS['payout_schedule_note']),
            'refund_window_days' => isset($rows['refund_window_days'])
                ? (int) $rows['refund_window_days']
                : self::DEFAULT_FINANCE_SETTINGS['refund_window_days'],
        ];
    }

    /**
     * Persist finance settings into system_settings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateFinanceSettings(array $data, User $actor): array
    {
        $old = $this->getFinanceSettings();

        $pairs = [
            'currency' => strtoupper(trim((string) ($data['currency'] ?? $old['currency']))),
            'cash_on_service_enabled' => ! empty($data['cash_on_service_enabled']) ? '1' : '0',
            'online_gateway_enabled' => ! empty($data['online_gateway_enabled']) ? '1' : '0',
            'minimum_payout_amount' => number_format(max(0, (float) ($data['minimum_payout_amount'] ?? $old['minimum_payout_amount'])), 2, '.', ''),
            'payout_schedule_note' => trim((string) ($data['payout_schedule_note'] ?? $old['payout_schedule_note'])),
            'refund_window_days' => (string) max(0, (int) ($data['refund_window_days'] ?? $old['refund_window_days'])),
        ];

        foreach ($pairs as $key => $value) {
            SystemSetting::query()->updateOrCreate(
                ['group' => 'finance', 'key' => $key],
                ['value' => $value, 'is_public' => in_array($key, ['currency', 'cash_on_service_enabled', 'online_gateway_enabled'], true)]
            );
        }

        $new = $this->getFinanceSettings();

        $this->activityLogger->log(
            action: 'finance.settings_updated',
            summary: 'Updated financial system settings',
            actor: $actor,
            oldValues: ['setting_group' => 'finance', 'setting_key' => 'finance_defaults'],
            newValues: ['setting_group' => 'finance', 'setting_key' => 'finance_defaults', 'status' => 'updated']
        );

        return $new;
    }

    /**
     * Create a payment record for a booking, deriving amount from booking snapshot.
     */
    public function createPaymentRecord(
        Booking $booking,
        PaymentMethod $method,
        ?User $actor = null,
        ?string $reference = null,
        ?string $notes = null,
        bool $reuseOpenPending = false
    ): Payment {
        if ($method === PaymentMethod::OnlineGateway) {
            $gatewayEnabled = IntegrationSetting::query()
                ->where('category', 'payment')
                ->where('is_enabled', true)
                ->exists();

            if (! $gatewayEnabled) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Online payment gateway is currently disabled. Use Cash on Service or enable a payment gateway first.',
                ]);
            }
        }

        if ($method === PaymentMethod::CashOnService && ! $this->getFinanceSettings()['cash_on_service_enabled']) {
            throw ValidationException::withMessages([
                'payment_method' => 'Cash on Service is currently disabled in financial settings.',
            ]);
        }

        return DB::transaction(function () use ($booking, $method, $actor, $reference, $notes, $reuseOpenPending): Payment {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedBooking->status, [BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Expired], true)) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Cannot create a payment record for a cancelled, rejected, or expired booking.',
                ]);
            }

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

            $openPending = Payment::query()
                ->where('booking_id', $lockedBooking->id)
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Initiated->value])
                ->first();

            if ($openPending) {
                if ($reuseOpenPending && $openPending->payment_method === $method) {
                    return $openPending->load(['booking', 'transactions', 'earning', 'refunds']);
                }

                throw ValidationException::withMessages([
                    'booking_id' => 'An active pending payment already exists for this booking.',
                ]);
            }

            $amount = round((float) $lockedBooking->estimated_total_snapshot, 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Booking estimated total must be greater than zero to create a payment record.',
                ]);
            }

            $settings = $this->getFinanceSettings();

            $activeProviderKey = null;
            if ($method === PaymentMethod::OnlineGateway) {
                $activeProviderKey = IntegrationSetting::query()
                    ->where('category', 'payment')
                    ->where('is_enabled', true)
                    ->value('provider_key');
            }

            $payment = Payment::query()->create([
                'payment_number' => $this->generateUniqueNumber('PAY', Payment::class, 'payment_number'),
                'booking_id' => $lockedBooking->id,
                'customer_id' => $lockedBooking->customer_id,
                'mistri_id' => $lockedBooking->mistri_id,
                'payment_method' => $method,
                'status' => PaymentStatus::Pending,
                'amount' => $amount,
                'refunded_amount' => 0,
                'currency' => $settings['currency'],
                'gateway_key' => $activeProviderKey,
                'reference_number' => $reference ? trim($reference) : null,
                'notes' => $notes ? trim($notes) : null,
            ]);

            $this->recordPaymentTransaction(
                payment: $payment,
                actor: $actor,
                type: 'charge',
                status: PaymentStatus::Pending->value,
                amount: $amount,
                reference: $reference,
                remarks: $notes ?? 'Payment record created'
            );

            $this->activityLogger->log(
                action: 'payment.created',
                summary: "Created {$method->label()} payment {$payment->payment_number} for booking {$lockedBooking->booking_number}",
                actor: $actor,
                subject: $payment,
                newValues: ['status' => PaymentStatus::Pending->value, 'name' => $payment->payment_number]
            );

            return $payment->load(['booking', 'transactions', 'earning', 'refunds']);
        });
    }

    /**
     * Confirm a Cash on Service payment and generate the MistriEarning snapshot.
     */
    public function confirmCashOnService(
        Payment $payment,
        User $actor,
        ?string $reference = null,
        ?string $notes = null
    ): Payment {
        return DB::transaction(function () use ($payment, $actor, $reference, $notes): Payment {
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->payment_method !== PaymentMethod::CashOnService) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Only Cash on Service payments can be confirmed through this workflow.',
                ]);
            }

            if (in_array($lockedPayment->status, [
                PaymentStatus::Paid,
                PaymentStatus::PartiallyRefunded,
                PaymentStatus::Refunded,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => 'This payment has already been confirmed.',
                ]);
            }

            if (in_array($lockedPayment->status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Failed or cancelled payments cannot be confirmed.',
                ]);
            }

            $duplicatePaid = Payment::query()
                ->where('booking_id', $lockedPayment->booking_id)
                ->whereKeyNot($lockedPayment->id)
                ->whereIn('status', [
                    PaymentStatus::Paid->value,
                    PaymentStatus::PartiallyRefunded->value,
                    PaymentStatus::Refunded->value,
                ])
                ->exists();

            if ($duplicatePaid) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Another payment for this booking is already marked as paid.',
                ]);
            }

            $booking = Booking::query()
                ->with('service')
                ->whereKey($lockedPayment->booking_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status !== BookingStatus::Completed) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Booking must be completed before confirming Cash on Service.',
                ]);
            }

            if (! $booking->mistri_id) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Booking must have an assigned Mistri before settlement.',
                ]);
            }

            $grossAmount = round((float) $lockedPayment->amount, 2);

            $lockedPayment->update([
                'mistri_id' => $booking->mistri_id,
                'status' => PaymentStatus::Paid,
                'reference_number' => $reference ? trim($reference) : $lockedPayment->reference_number,
                'confirmed_by' => $actor->id,
                'paid_at' => now(),
                'notes' => $notes ? trim($notes) : $lockedPayment->notes,
            ]);

            $this->recordPaymentTransaction(
                payment: $lockedPayment,
                actor: $actor,
                type: 'confirmation',
                status: PaymentStatus::Paid->value,
                amount: $grossAmount,
                reference: $reference,
                remarks: $notes ?? 'Cash on Service payment confirmed'
            );

            $this->activityLogger->log(
                action: 'payment.confirmed',
                summary: "Confirmed Cash on Service payment {$lockedPayment->payment_number} for booking {$booking->booking_number}",
                actor: $actor,
                subject: $lockedPayment,
                oldValues: ['status' => PaymentStatus::Pending->value],
                newValues: ['status' => PaymentStatus::Paid->value, 'name' => $lockedPayment->payment_number]
            );

            return $lockedPayment->fresh(['booking', 'transactions', 'earning', 'refunds']);
        });
    }

    /**
     * Mark a pending/initiated payment as failed.
     */
    public function markPaymentFailed(Payment $payment, User $actor, ?string $reason = null): Payment
    {
        return DB::transaction(function () use ($payment, $actor, $reason): Payment {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [PaymentStatus::Pending, PaymentStatus::Initiated], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending or initiated payments can be marked as failed.',
                ]);
            }

            $oldStatus = $locked->status->value;
            $locked->update([
                'status' => PaymentStatus::Failed,
                'notes' => $reason ? trim($reason) : $locked->notes,
            ]);

            $this->recordPaymentTransaction(
                payment: $locked,
                actor: $actor,
                type: 'failure',
                status: PaymentStatus::Failed->value,
                amount: (float) $locked->amount,
                remarks: $reason ?? 'Payment marked as failed'
            );

            $this->activityLogger->log(
                action: 'payment.failed',
                summary: "Marked payment {$locked->payment_number} as failed",
                actor: $actor,
                subject: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => PaymentStatus::Failed->value, 'reason' => $reason]
            );

            return $locked->fresh(['booking', 'transactions', 'earning', 'refunds']);
        });
    }

    /**
     * Cancel a pending/initiated payment.
     */
    public function cancelPayment(Payment $payment, User $actor, ?string $reason = null): Payment
    {
        return DB::transaction(function () use ($payment, $actor, $reason): Payment {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [PaymentStatus::Pending, PaymentStatus::Initiated], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending or initiated payments can be cancelled.',
                ]);
            }

            $oldStatus = $locked->status->value;
            $locked->update([
                'status' => PaymentStatus::Cancelled,
                'notes' => $reason ? trim($reason) : $locked->notes,
            ]);

            $this->recordPaymentTransaction(
                payment: $locked,
                actor: $actor,
                type: 'cancellation',
                status: PaymentStatus::Cancelled->value,
                amount: (float) $locked->amount,
                remarks: $reason ?? 'Payment cancelled'
            );

            $this->activityLogger->log(
                action: 'payment.cancelled',
                summary: "Cancelled payment {$locked->payment_number}",
                actor: $actor,
                subject: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => PaymentStatus::Cancelled->value, 'reason' => $reason]
            );

            return $locked->fresh(['booking', 'transactions', 'earning', 'refunds']);
        });
    }

    /**
     * Create or update a commission rule (no retroactive changes to existing MistriEarning rows).
     *
     * @param  array<string, mixed>  $data
     */
    public function saveCommissionRule(array $data, User $actor): CommissionRule
    {
        $type = (string) ($data['commission_type'] ?? 'percentage');
        $value = round((float) ($data['commission_value'] ?? 0), 2);
        $categoryId = ! empty($data['category_id']) ? (int) $data['category_id'] : null;
        $serviceId = ! empty($data['service_id']) ? (int) $data['service_id'] : null;
        $partnerId = ! empty($data['partner_id']) ? (int) $data['partner_id'] : null;
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        $effectiveFrom = ! empty($data['effective_from'])
            ? Carbon::parse((string) $data['effective_from'], config('app.timezone', 'Asia/Kolkata'))
            : now();

        if (! in_array($type, ['percentage', 'fixed'], true)) {
            throw ValidationException::withMessages([
                'commission_type' => 'Commission type must be percentage or fixed.',
            ]);
        }

        if ($type === 'percentage' && ($value < 0 || $value > 100)) {
            throw ValidationException::withMessages([
                'commission_value' => 'Percentage commission must be between 0 and 100.',
            ]);
        }

        if ($type === 'fixed' && $value < 0) {
            throw ValidationException::withMessages([
                'commission_value' => 'Fixed commission cannot be negative.',
            ]);
        }

        return DB::transaction(function () use ($type, $value, $categoryId, $serviceId, $partnerId, $isActive, $effectiveFrom, $actor): CommissionRule {
            if ($isActive) {
                CommissionRule::query()
                    ->where('category_id', $categoryId)
                    ->where('service_id', $serviceId)
                    ->where('partner_id', $partnerId)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
            }

            $rule = CommissionRule::query()->create([
                'category_id' => $categoryId,
                'service_id' => $serviceId,
                'partner_id' => $partnerId,
                'commission_type' => $type,
                'commission_value' => $value,
                'is_active' => $isActive,
                'effective_from' => $effectiveFrom,
                'created_by' => $actor->id,
            ]);

            $this->activityLogger->log(
                action: 'commission.updated',
                summary: "Configured {$type} commission rule ({$value})",
                actor: $actor,
                subject: $rule,
                newValues: ['is_active' => $isActive, 'status' => $type]
            );

            return $rule->fresh(['category', 'service', 'partner', 'creator']);
        });
    }

    /**
     * Resolve active commission rule for a booking:
     * partner+service -> partner -> service -> category -> global.
     */
    public function resolveActiveRuleForBooking(Booking $booking): ?CommissionRule
    {
        $now = now();
        $booking->loadMissing('service:id,category_id');
        $serviceId = $booking->service_id;
        $categoryId = $booking->service?->category_id;
        $partnerId = $booking->mistri_id;

        if ($partnerId && $serviceId) {
            $partnerServiceRule = CommissionRule::query()
                ->where('partner_id', $partnerId)
                ->where('service_id', $serviceId)
                ->where('is_active', true)
                ->where('effective_from', '<=', $now)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($partnerServiceRule) {
                return $partnerServiceRule;
            }
        }

        if ($partnerId) {
            $partnerRule = CommissionRule::query()
                ->where('partner_id', $partnerId)
                ->whereNull('service_id')
                ->where(function ($q) use ($categoryId): void {
                    $q->whereNull('category_id');
                    if ($categoryId) {
                        $q->orWhere('category_id', $categoryId);
                    }
                })
                ->where('is_active', true)
                ->where('effective_from', '<=', $now)
                ->orderByRaw('CASE WHEN category_id IS NOT NULL THEN 0 ELSE 1 END')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($partnerRule) {
                return $partnerRule;
            }
        }

        if ($serviceId) {
            $serviceRule = CommissionRule::query()
                ->whereNull('partner_id')
                ->where('service_id', $serviceId)
                ->where('is_active', true)
                ->where('effective_from', '<=', $now)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($serviceRule) {
                return $serviceRule;
            }
        }

        if ($categoryId) {
            $categoryRule = CommissionRule::query()
                ->whereNull('partner_id')
                ->where('category_id', $categoryId)
                ->whereNull('service_id')
                ->where('is_active', true)
                ->where('effective_from', '<=', $now)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($categoryRule) {
                return $categoryRule;
            }
        }

        return CommissionRule::query()
            ->whereNull('partner_id')
            ->whereNull('category_id')
            ->whereNull('service_id')
            ->where('is_active', true)
            ->where('effective_from', '<=', $now)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Authoritative eligibility check for Partner Pay-on-Service cash collection.
     *
     * @return array{eligible: bool, reason: ?string, missing_commission_rule: bool, payment: ?Payment}
     */
    public function cashCollectionEligibility(Booking $booking): array
    {
        if ($booking->status !== BookingStatus::Completed) {
            return [
                'eligible' => false,
                'reason' => 'Cash can only be collected after the booking is completed.',
                'missing_commission_rule' => false,
                'payment' => null,
            ];
        }

        if (! $booking->mistri_id) {
            return [
                'eligible' => false,
                'reason' => 'Booking has no assigned Mistri.',
                'missing_commission_rule' => false,
                'payment' => null,
            ];
        }

        $booking->loadMissing(['payments', 'service']);

        $alreadyPaid = $booking->payments->contains(fn (Payment $p): bool => in_array($p->status, [
            PaymentStatus::Paid,
            PaymentStatus::PartiallyRefunded,
            PaymentStatus::Refunded,
        ], true));

        if ($alreadyPaid) {
            return [
                'eligible' => false,
                'reason' => 'Payment for this booking has already been recorded.',
                'missing_commission_rule' => false,
                'payment' => null,
            ];
        }

        $pendingCash = $booking->payments
            ->where('payment_method', PaymentMethod::CashOnService)
            ->where('status', PaymentStatus::Pending)
            ->sortByDesc('id')
            ->first();

        if (! $pendingCash) {
            return [
                'eligible' => false,
                'reason' => 'No pending Pay on Service payment exists for this booking.',
                'missing_commission_rule' => false,
                'payment' => null,
            ];
        }

        if ($this->resolveActiveRuleForBooking($booking) === null) {
            return [
                'eligible' => false,
                'reason' => 'Cash collection unavailable: Admin must configure an active commission rule for this service or category.',
                'missing_commission_rule' => true,
                'payment' => $pendingCash,
            ];
        }

        return [
            'eligible' => true,
            'reason' => null,
            'missing_commission_rule' => false,
            'payment' => $pendingCash,
        ];
    }

    public function calculateCommissionAmount(float $grossAmount, CommissionRule $rule): float
    {
        if ($rule->commission_type === 'fixed') {
            return round(min($grossAmount, (float) $rule->commission_value), 2);
        }

        return round($grossAmount * ((float) $rule->commission_value / 100), 2);
    }

    /**
     * Reverse legacy MistriEarning rows linked to bookings that are not completed.
     * Preserves historical rows for auditability while excluding them from totals.
     */
    public function reverseIncompleteBookingEarnings(?User $actor = null): int
    {
        return DB::transaction(function () use ($actor): int {
            $staleEarnings = MistriEarning::query()
                ->with('booking:id,booking_number,status')
                ->where('status', '!=', 'reversed')
                ->whereHas('booking', fn ($q) => $q->where('status', '!=', BookingStatus::Completed->value))
                ->lockForUpdate()
                ->get();

            $count = 0;

            foreach ($staleEarnings as $earning) {
                $oldStatus = (string) $earning->status;
                $earning->update(['status' => 'reversed']);
                $count++;

                $bookingNumber = $earning->booking?->booking_number ?? (string) $earning->booking_id;
                $bookingStatus = $earning->booking?->status?->value ?? 'unknown';

                $this->activityLogger->log(
                    action: 'earning.reversed_incomplete_booking',
                    summary: "Reversed legacy earning #{$earning->id} for incomplete booking {$bookingNumber} ({$bookingStatus})",
                    actor: $actor,
                    subject: $earning,
                    oldValues: ['status' => $oldStatus],
                    newValues: ['status' => 'reversed', 'booking_status' => $bookingStatus]
                );
            }

            return $count;
        });
    }

    /**
     * Compute Mistri balance summary from completed bookings, authoritative commission ledgers,
     * and non-reversed MistriEarning snapshots using integer-paise precision.
     * Direct Cash/UPI collections are never withdrawable as platform payouts.
     *
     * @return array<string, float>
     */
    public function getMistriBalanceSummary(int $mistriId, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $completedBookings = Booking::query()
            ->where('mistri_id', $mistriId)
            ->where('status', BookingStatus::Completed->value)
            ->when($dateFrom !== null, fn ($q) => $q->whereDate('completed_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($q) => $q->whereDate('completed_at', '<=', $dateTo))
            ->with(['commissionLedger'])
            ->get(['id', 'estimated_total_snapshot', 'completed_at']);

        $bookingIds = $completedBookings->pluck('id')->all();

        $earningsByBooking = empty($bookingIds)
            ? collect()
            : MistriEarning::query()
                ->where('mistri_id', $mistriId)
                ->whereIn('booking_id', $bookingIds)
                ->orderByDesc('id')
                ->get()
                ->groupBy('booking_id');

        $totalGrossPaise = 0;
        $totalCommissionPaise = 0;
        $totalNetPaise = 0;
        $totalDeductedPaise = 0;

        foreach ($completedBookings as $booking) {
            $ledger = $booking->commissionLedger;
            $bookingEarnings = $earningsByBooking->get($booking->id, collect());
            $activeEarning = $bookingEarnings->first(fn (MistriEarning $e): bool => $e->status !== 'reversed');
            $hasAnyEarning = $bookingEarnings->isNotEmpty();

            if ($ledger !== null && $ledger->status !== BookingCommissionLedger::STATUS_REVERSED) {
                $grossPaise = $this->toPaise($ledger->booking_amount ?? $booking->estimated_total_snapshot);
                $commPaise = $this->toPaise($ledger->commission_amount ?? 0);
                $netPaise = max(0, $grossPaise - $commPaise);
                $totalDeductedPaise += $this->toPaise($ledger->wallet_deducted_amount ?? 0);
            } elseif ($activeEarning !== null) {
                $grossPaise = $this->toPaise($activeEarning->gross_amount);
                $commPaise = $this->toPaise($activeEarning->commission_amount);
                $netPaise = $this->toPaise($activeEarning->net_amount);
            } elseif ($hasAnyEarning) {
                // All earning rows for this booking were explicitly reversed and no active ledger exists.
                continue;
            } else {
                $grossPaise = $this->toPaise($booking->estimated_total_snapshot);
                $commPaise = 0;
                $netPaise = $grossPaise;
            }

            $totalGrossPaise += $grossPaise;
            $totalCommissionPaise += $commPaise;
            $totalNetPaise += $netPaise;
        }

        $withdrawableOnlineNet = (float) MistriEarning::query()
            ->where('mistri_id', $mistriId)
            ->where('status', '!=', 'reversed')
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Completed->value))
            ->whereHas('payment', fn ($q) => $q->where('payment_method', PaymentMethod::OnlineGateway->value))
            ->sum('net_amount');

        $pendingPayouts = (float) MistriPayout::query()
            ->where('mistri_id', $mistriId)
            ->whereIn('status', ['requested', 'approved'])
            ->sum('amount');

        $paidOut = (float) MistriPayout::query()
            ->where('mistri_id', $mistriId)
            ->where('status', 'processed')
            ->sum('amount');

        $availableBalance = round(max(0, $withdrawableOnlineNet - $pendingPayouts - $paidOut), 2);

        return [
            'total_gross' => $this->fromPaise($totalGrossPaise),
            'total_commission' => $this->fromPaise($totalCommissionPaise),
            'total_commission_deducted' => $this->fromPaise($totalDeductedPaise),
            'total_net_earned' => $this->fromPaise($totalNetPaise),
            'pending_payouts' => round($pendingPayouts, 2),
            'paid_out' => round($paidOut, 2),
            'available_balance' => $availableBalance,
        ];
    }

    private function toPaise(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fromPaise(int $paise): float
    {
        return round($paise / 100, 2);
    }

    /**
     * Create a Mistri payout request inside a DB transaction with row locking.
     */
    public function requestPayout(
        User $mistri,
        float $amount,
        string $payoutMethod,
        string $accountIdentifier,
        ?User $actor = null
    ): MistriPayout {
        $amount = round($amount, 2);
        $settings = $this->getFinanceSettings();
        $minPayout = (float) $settings['minimum_payout_amount'];

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Payout amount must be greater than zero.',
            ]);
        }

        if ($amount < $minPayout) {
            throw ValidationException::withMessages([
                'amount' => "Minimum payout request amount is {$minPayout}.",
            ]);
        }

        if (! in_array($payoutMethod, ['bank_transfer', 'upi'], true)) {
            throw ValidationException::withMessages([
                'payout_method' => 'Payout method must be bank_transfer or upi.',
            ]);
        }

        $maskedAccount = $this->maskAccountIdentifier($accountIdentifier);

        return DB::transaction(function () use ($mistri, $amount, $payoutMethod, $maskedAccount, $actor): MistriPayout {
            // Lock all earnings and existing payouts for this Mistri to prevent concurrent over-withdrawal.
            MistriEarning::query()->where('mistri_id', $mistri->id)->lockForUpdate()->get();
            MistriPayout::query()->where('mistri_id', $mistri->id)->lockForUpdate()->get();

            $balance = $this->getMistriBalanceSummary($mistri->id);
            if ($balance['available_balance'] <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Payout requests are disabled for direct Cash/UPI customer collections.',
                ]);
            }

            if ($amount > $balance['available_balance']) {
                throw ValidationException::withMessages([
                    'amount' => "Requested payout ({$amount}) exceeds available balance ({$balance['available_balance']}).",
                ]);
            }

            $payout = MistriPayout::query()->create([
                'payout_number' => $this->generateUniqueNumber('PO', MistriPayout::class, 'payout_number'),
                'mistri_id' => $mistri->id,
                'amount' => $amount,
                'status' => 'requested',
                'payout_method' => $payoutMethod,
                'payout_account_masked' => $maskedAccount,
            ]);

            PayoutTransaction::query()->create([
                'mistri_payout_id' => $payout->id,
                'actor_id' => ($actor ?? $mistri)->id,
                'from_status' => null,
                'to_status' => 'requested',
                'remarks' => 'Payout requested by Mistri',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'payout.requested',
                summary: "Mistri payout {$payout->payout_number} requested for {$amount}",
                actor: $actor ?? $mistri,
                subject: $payout,
                newValues: ['status' => 'requested', 'name' => $payout->payout_number]
            );

            return $payout->load(['mistri', 'transactions']);
        });
    }

    /**
     * Approve or reject a requested Mistri payout.
     */
    public function reviewPayout(
        MistriPayout $payout,
        User $actor,
        string $decision,
        ?string $reason = null
    ): MistriPayout {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Decision must be approve or reject.',
            ]);
        }

        if ($decision === 'reject' && trim((string) $reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required when rejecting a payout.',
            ]);
        }

        return DB::transaction(function () use ($payout, $actor, $decision, $reason): MistriPayout {
            $locked = MistriPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages([
                    'status' => 'Only requested payouts can be approved or rejected.',
                ]);
            }

            $toStatus = $decision === 'approve' ? 'approved' : 'rejected';

            $locked->update([
                'status' => $toStatus,
                'rejection_reason' => $decision === 'reject' ? trim((string) $reason) : null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            PayoutTransaction::query()->create([
                'mistri_payout_id' => $locked->id,
                'actor_id' => $actor->id,
                'from_status' => 'requested',
                'to_status' => $toStatus,
                'remarks' => $decision === 'reject' ? trim((string) $reason) : 'Payout approved by admin',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: $decision === 'approve' ? 'payout.approved' : 'payout.rejected',
                summary: "Payout {$locked->payout_number} {$toStatus}",
                actor: $actor,
                subject: $locked,
                oldValues: ['status' => 'requested'],
                newValues: ['status' => $toStatus, 'reason' => $reason]
            );

            return $locked->fresh(['mistri', 'transactions', 'reviewer', 'processor']);
        });
    }

    /**
     * Manually mark an approved payout as processed with an external reference.
     */
    public function processPayout(
        MistriPayout $payout,
        User $actor,
        string $manualReference,
        ?string $remarks = null
    ): MistriPayout {
        $manualReference = trim($manualReference);
        if ($manualReference === '') {
            throw ValidationException::withMessages([
                'manual_reference' => 'A manual payout reference number is required.',
            ]);
        }

        return DB::transaction(function () use ($payout, $actor, $manualReference, $remarks): MistriPayout {
            $locked = MistriPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages([
                    'status' => 'Only approved payouts can be processed.',
                ]);
            }

            $locked->update([
                'status' => 'processed',
                'manual_reference' => $manualReference,
                'processed_by' => $actor->id,
                'processed_at' => now(),
            ]);

            PayoutTransaction::query()->create([
                'mistri_payout_id' => $locked->id,
                'actor_id' => $actor->id,
                'from_status' => 'approved',
                'to_status' => 'processed',
                'reference' => $manualReference,
                'remarks' => $remarks ? trim($remarks) : 'Manual payout processed',
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'payout.processed',
                summary: "Processed payout {$locked->payout_number} (ref: {$manualReference})",
                actor: $actor,
                subject: $locked,
                oldValues: ['status' => 'approved'],
                newValues: ['status' => 'processed', 'name' => $locked->payout_number]
            );

            return $locked->fresh(['mistri', 'transactions', 'reviewer', 'processor']);
        });
    }

    /**
     * Request a full or partial refund against a paid payment.
     */
    public function requestRefund(
        Payment $payment,
        User $actor,
        float $amount,
        string $reason
    ): Refund {
        $amount = round($amount, 2);
        $reason = trim($reason);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Refund amount must be greater than zero.',
            ]);
        }

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A refund reason is required.',
            ]);
        }

        return DB::transaction(function () use ($payment, $actor, $amount, $reason): Refund {
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedPayment->status, [
                PaymentStatus::Paid,
                PaymentStatus::PartiallyRefunded,
            ], true)) {
                throw ValidationException::withMessages([
                    'payment_id' => 'Refunds can only be requested for paid or partially refunded payments.',
                ]);
            }

            $openRefundTotal = (float) Refund::query()
                ->where('payment_id', $lockedPayment->id)
                ->whereIn('status', ['requested', 'approved'])
                ->lockForUpdate()
                ->sum('amount');

            $remaining = round((float) $lockedPayment->amount - (float) $lockedPayment->refunded_amount - $openRefundTotal, 2);

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => "Refund amount ({$amount}) exceeds remaining refundable balance ({$remaining}).",
                ]);
            }

            $refund = Refund::query()->create([
                'refund_number' => $this->generateUniqueNumber('REF', Refund::class, 'refund_number'),
                'payment_id' => $lockedPayment->id,
                'booking_id' => $lockedPayment->booking_id,
                'requested_by' => $actor->id,
                'amount' => $amount,
                'reason' => $reason,
                'status' => 'requested',
            ]);

            $this->activityLogger->log(
                action: 'refund.requested',
                summary: "Requested refund {$refund->refund_number} for payment {$lockedPayment->payment_number} ({$amount})",
                actor: $actor,
                subject: $refund,
                newValues: ['status' => 'requested', 'reason' => $reason]
            );

            return $refund->load(['payment', 'booking', 'requester']);
        });
    }

    /**
     * Approve or reject a requested refund.
     */
    public function reviewRefund(
        Refund $refund,
        User $actor,
        string $decision,
        ?string $reason = null
    ): Refund {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Decision must be approve or reject.',
            ]);
        }

        if ($decision === 'reject' && trim((string) $reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required when rejecting a refund.',
            ]);
        }

        return DB::transaction(function () use ($refund, $actor, $decision, $reason): Refund {
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages([
                    'status' => 'Only requested refunds can be approved or rejected.',
                ]);
            }

            $toStatus = $decision === 'approve' ? 'approved' : 'rejected';

            $locked->update([
                'status' => $toStatus,
                'rejection_reason' => $decision === 'reject' ? trim((string) $reason) : null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            $this->activityLogger->log(
                action: $decision === 'approve' ? 'refund.approved' : 'refund.rejected',
                summary: "Refund {$locked->refund_number} {$toStatus}",
                actor: $actor,
                subject: $locked,
                oldValues: ['status' => 'requested'],
                newValues: ['status' => $toStatus, 'reason' => $reason]
            );

            return $locked->fresh(['payment', 'booking', 'requester', 'reviewer', 'processor']);
        });
    }

    /**
     * Process an approved refund manually and update payment refunded_amount & status.
     */
    public function processRefund(
        Refund $refund,
        User $actor,
        string $manualReference,
        ?string $remarks = null
    ): Refund {
        $manualReference = trim($manualReference);
        if ($manualReference === '') {
            throw ValidationException::withMessages([
                'manual_reference' => 'A manual refund reference number is required.',
            ]);
        }

        return DB::transaction(function () use ($refund, $actor, $manualReference, $remarks): Refund {
            $lockedRefund = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->status !== 'approved') {
                throw ValidationException::withMessages([
                    'status' => 'Only approved refunds can be processed.',
                ]);
            }

            $lockedPayment = Payment::query()->whereKey($lockedRefund->payment_id)->lockForUpdate()->firstOrFail();

            $newRefundedAmount = round((float) $lockedPayment->refunded_amount + (float) $lockedRefund->amount, 2);
            if ($newRefundedAmount > (float) $lockedPayment->amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Total refunded amount cannot exceed original paid amount.',
                ]);
            }

            $newPaymentStatus = $newRefundedAmount >= round((float) $lockedPayment->amount, 2)
                ? PaymentStatus::Refunded
                : PaymentStatus::PartiallyRefunded;

            $lockedRefund->update([
                'status' => 'processed',
                'manual_reference' => $manualReference,
                'processed_by' => $actor->id,
                'processed_at' => now(),
            ]);

            $lockedPayment->update([
                'refunded_amount' => $newRefundedAmount,
                'status' => $newPaymentStatus,
            ]);

            $this->recordPaymentTransaction(
                payment: $lockedPayment,
                actor: $actor,
                type: 'refund',
                status: $newPaymentStatus->value,
                amount: (float) $lockedRefund->amount,
                reference: $manualReference,
                remarks: $remarks ?? "Refund {$lockedRefund->refund_number} processed"
            );

            $this->activityLogger->log(
                action: 'refund.processed',
                summary: "Processed refund {$lockedRefund->refund_number} ({$lockedRefund->amount})",
                actor: $actor,
                subject: $lockedRefund,
                oldValues: ['status' => 'approved'],
                newValues: ['status' => 'processed', 'name' => $lockedRefund->refund_number]
            );

            return $lockedRefund->fresh(['payment', 'booking', 'requester', 'reviewer', 'processor']);
        });
    }

    /**
     * Return safe, non-secret gateway configuration state.
     *
     * @return array<string, mixed>
     */
    public function getGatewayConfig(string $providerKey = 'razorpay'): array
    {
        $setting = IntegrationSetting::query()
            ->where('category', 'payment')
            ->where('provider_key', $providerKey)
            ->first();

        $public = $setting?->public_config ?? [];
        $credState = $setting ? $setting->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
        $creds = $credState['credentials'];
        $keyId = (string) ($creds['key_id'] ?? '');

        return [
            'provider_key' => $providerKey,
            'label' => 'Razorpay',
            'is_enabled' => (bool) ($setting?->is_enabled ?? false),
            'is_default' => (bool) ($setting?->is_default ?? false),
            'mode' => (string) ($public['mode'] ?? 'test'),
            'has_credentials' => ! $credState['unreadable'] && ! empty($creds['key_id']) && ! empty($creds['key_secret']),
            'credentials_unreadable' => $credState['unreadable'],
            'key_id_masked' => $keyId !== '' ? $this->maskAccountIdentifier($keyId) : null,
            'updated_at' => $setting?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Update payment gateway configuration in IntegrationSetting without exposing secrets.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateGatewayConfig(string $providerKey, array $data, User $actor): array
    {
        $setting = IntegrationSetting::query()->firstOrNew([
            'category' => 'payment',
            'provider_key' => $providerKey,
        ]);

        $wasEnabled = (bool) $setting->is_enabled;
        $isEnabled = array_key_exists('is_enabled', $data) ? (bool) $data['is_enabled'] : $wasEnabled;
        $mode = in_array(($data['mode'] ?? 'test'), ['test', 'live'], true) ? (string) $data['mode'] : 'test';

        $credState = $setting->exists ? $setting->readCredentialsSafely() : ['credentials' => [], 'unreadable' => false];
        $existingCreds = $credState['credentials'];
        $newKeyId = trim((string) ($data['key_id'] ?? ''));
        $newKeySecret = trim((string) ($data['key_secret'] ?? ''));
        $newWebhookSecret = trim((string) ($data['webhook_secret'] ?? ''));
        $anyUpdated = $newKeyId !== '' || $newKeySecret !== '' || $newWebhookSecret !== '';

        if ($newKeyId !== '') {
            $existingCreds['key_id'] = $newKeyId;
        }
        if ($newKeySecret !== '') {
            $existingCreds['key_secret'] = $newKeySecret;
        }
        if ($newWebhookSecret !== '') {
            $existingCreds['webhook_secret'] = $newWebhookSecret;
        }

        if ($isEnabled && (empty($existingCreds['key_id']) || empty($existingCreds['key_secret']))) {
            throw ValidationException::withMessages([
                'is_enabled' => 'Gateway credentials (Key ID and Key Secret) must be configured before enabling the gateway.',
            ]);
        }

        $attributes = [
            'is_enabled' => $isEnabled,
            'is_default' => (bool) ($data['is_default'] ?? $setting->is_default ?? false),
            'public_config' => [
                'mode' => $mode,
            ],
            'updated_by' => $actor->id,
        ];
        if (! $credState['unreadable']) {
            $attributes['encrypted_credentials'] = $existingCreds;
        }

        $setting->fill($attributes);
        $setting->save();

        if ($credState['unreadable'] && $anyUpdated) {
            $setting->replaceUnreadableCredentials($existingCreds);
            $setting = $setting->fresh();
        }

        $this->activityLogger->log(
            action: 'gateway.configuration_updated',
            summary: "Updated {$providerKey} payment gateway configuration",
            actor: $actor,
            subject: $setting,
            oldValues: ['is_enabled' => $wasEnabled, 'provider_code' => $providerKey],
            newValues: ['is_enabled' => $isEnabled, 'provider_code' => $providerKey]
        );

        return $this->getGatewayConfig($providerKey);
    }

    /**
     * Build real database financial report aggregates.
     *
     * @return array<string, mixed>
     */
    public function getReportSummary(?string $fromDate = null, ?string $toDate = null): array
    {
        $tz = config('app.timezone', 'Asia/Kolkata');
        $from = $fromDate ? Carbon::parse($fromDate, $tz)->startOfDay() : null;
        $to = $toDate ? Carbon::parse($toDate, $tz)->endOfDay() : null;

        $paymentQuery = Payment::query();
        $earningQuery = MistriEarning::query();
        $payoutQuery = MistriPayout::query();
        $refundQuery = Refund::query();

        if ($from) {
            $paymentQuery->where('created_at', '>=', $from);
            $earningQuery->where('calculated_at', '>=', $from);
            $payoutQuery->where('created_at', '>=', $from);
            $refundQuery->where('created_at', '>=', $from);
        }

        if ($to) {
            $paymentQuery->where('created_at', '<=', $to);
            $earningQuery->where('calculated_at', '<=', $to);
            $payoutQuery->where('created_at', '<=', $to);
            $refundQuery->where('created_at', '<=', $to);
        }

        $paidStatuses = [
            PaymentStatus::Paid->value,
            PaymentStatus::PartiallyRefunded->value,
            PaymentStatus::Refunded->value,
        ];

        $grossCollected = (float) (clone $paymentQuery)->whereIn('status', $paidStatuses)->sum('amount');
        $totalRefunded = (float) (clone $paymentQuery)->whereIn('status', $paidStatuses)->sum('refunded_amount');
        $pendingAmount = (float) (clone $paymentQuery)->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Initiated->value])->sum('amount');

        $totalCommission = (float) (clone $earningQuery)->sum('commission_amount');
        $totalMistriNet = (float) (clone $earningQuery)->sum('net_amount');

        $payoutsProcessed = (float) (clone $payoutQuery)->where('status', 'processed')->sum('amount');
        $payoutsPending = (float) (clone $payoutQuery)->whereIn('status', ['requested', 'approved'])->sum('amount');

        return [
            'gross_collected' => round($grossCollected, 2),
            'total_refunded' => round($totalRefunded, 2),
            'net_collected' => round(max(0, $grossCollected - $totalRefunded), 2),
            'pending_collection_amount' => round($pendingAmount, 2),
            'total_commission' => round($totalCommission, 2),
            'total_mistri_net_earnings' => round($totalMistriNet, 2),
            'payouts_processed' => round($payoutsProcessed, 2),
            'payouts_pending' => round($payoutsPending, 2),
            'counts' => [
                'payments_total' => (clone $paymentQuery)->count(),
                'payments_paid' => (clone $paymentQuery)->whereIn('status', $paidStatuses)->count(),
                'payments_pending_cos' => (clone $paymentQuery)->where('payment_method', PaymentMethod::CashOnService->value)->where('status', PaymentStatus::Pending->value)->count(),
                'refunds_pending' => (clone $refundQuery)->whereIn('status', ['requested', 'approved'])->count(),
                'payouts_pending' => (clone $payoutQuery)->whereIn('status', ['requested', 'approved'])->count(),
            ],
        ];
    }

    protected function recordPaymentTransaction(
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
            'reference' => $reference ? trim($reference) : null,
            'remarks' => $remarks ? trim($remarks) : null,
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

    protected function maskAccountIdentifier(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '****';
        }

        if (str_contains($trimmed, '@')) {
            [$local, $domain] = explode('@', $trimmed, 2);
            $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

            return $visible.'***@'.$domain;
        }

        $len = mb_strlen($trimmed);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', max(4, $len - 4)).mb_substr($trimmed, -4);
    }
}
