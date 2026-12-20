<?php

namespace App\Services\Finance;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingCommissionLedger;
use App\Models\BookingOtp;
use App\Models\CommissionRule;
use App\Models\MistriEarning;
use App\Models\PartnerWalletAccount;
use App\Models\PartnerWalletRecharge;
use App\Models\PartnerWalletTransaction;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerWalletService
{
    public function __construct(
        private readonly FinanceService $financeService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function getOrCreateWalletAccount(int $partnerId): PartnerWalletAccount
    {
        return PartnerWalletAccount::query()->firstOrCreate(
            ['partner_id' => $partnerId],
            [
                'balance' => '0.00',
                'outstanding_balance' => '0.00',
                'currency' => 'INR',
                'status' => PartnerWalletAccount::STATUS_ACTIVE,
            ]
        );
    }

    public function hasOutstandingBalance(int $partnerId): bool
    {
        $outstanding = PartnerWalletAccount::query()
            ->where('partner_id', $partnerId)
            ->value('outstanding_balance');

        return $outstanding !== null && $this->toPaise($outstanding) > 0;
    }

    public function getOutstandingBalance(int $partnerId): string
    {
        $outstanding = PartnerWalletAccount::query()
            ->where('partner_id', $partnerId)
            ->value('outstanding_balance');

        return $this->fromPaise($this->toPaise($outstanding ?? '0.00'));
    }

    /**
     * Calculate and settle platform commission exactly once after booking completion.
     * Supports safe retry when a missing commission rule is later configured by Admin.
     */
    public function settleBookingCommission(Booking $booking, User $actor): BookingCommissionLedger
    {
        return DB::transaction(function () use ($booking, $actor): BookingCommissionLedger {
            $lockedBooking = Booking::query()
                ->with('service:id,category_id')
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBooking->status !== BookingStatus::Completed) {
                throw ValidationException::withMessages([
                    'status' => 'Commission can only be settled after the booking is completed.',
                ]);
            }

            if (! $lockedBooking->mistri_id) {
                throw ValidationException::withMessages([
                    'mistri_id' => 'Booking has no assigned Partner for commission settlement.',
                ]);
            }

            $existingLedger = BookingCommissionLedger::query()
                ->where('booking_id', $lockedBooking->id)
                ->lockForUpdate()
                ->first();

            if ($existingLedger !== null && $existingLedger->status !== BookingCommissionLedger::STATUS_RULE_MISSING) {
                return $existingLedger;
            }

            $partnerId = (int) $lockedBooking->mistri_id;
            $account = $this->lockOrCreateAccount($partnerId);
            $bookingAmountPaise = $this->toPaise($lockedBooking->estimated_total_snapshot ?? '0.00');

            $rule = $this->financeService->resolveActiveRuleForBooking($lockedBooking);

            if ($rule === null) {
                $ledger = $existingLedger ?? BookingCommissionLedger::query()->create([
                    'booking_id' => $lockedBooking->id,
                    'partner_id' => $partnerId,
                    'commission_rule_id' => null,
                    'booking_amount' => $this->fromPaise($bookingAmountPaise),
                    'commission_rate' => null,
                    'commission_amount' => null,
                    'wallet_deducted_amount' => '0.00',
                    'outstanding_amount' => '0.00',
                    'status' => BookingCommissionLedger::STATUS_RULE_MISSING,
                    'calculated_at' => null,
                    'settled_at' => null,
                    'metadata' => ['reason' => 'No active commission rule configured at completion.'],
                ]);

                $this->alertAdminsMissingCommissionRule($lockedBooking);

                return $ledger;
            }

            $commissionPaise = $this->calculateCommissionPaise($bookingAmountPaise, $rule);
            $walletBalancePaise = $this->toPaise($account->balance);
            $outstandingPaise = $this->toPaise($account->outstanding_balance);

            $deductPaise = min($walletBalancePaise, $commissionPaise);
            $unpaidPaise = max(0, $commissionPaise - $deductPaise);

            $newBalancePaise = $walletBalancePaise - $deductPaise;
            $newOutstandingPaise = $outstandingPaise + $unpaidPaise;

            $account->update([
                'balance' => $this->fromPaise($newBalancePaise),
                'outstanding_balance' => $this->fromPaise($newOutstandingPaise),
            ]);

            $ledgerStatus = match (true) {
                $unpaidPaise === 0 => BookingCommissionLedger::STATUS_DEDUCTED,
                $deductPaise > 0 => BookingCommissionLedger::STATUS_PARTIALLY_DEDUCTED,
                default => BookingCommissionLedger::STATUS_OUTSTANDING,
            };

            $now = now();
            $ledgerPayload = [
                'partner_id' => $partnerId,
                'commission_rule_id' => $rule->id,
                'booking_amount' => $this->fromPaise($bookingAmountPaise),
                'commission_rate' => $this->fromPaise($this->toPaise($rule->commission_value)),
                'commission_amount' => $this->fromPaise($commissionPaise),
                'wallet_deducted_amount' => $this->fromPaise($deductPaise),
                'outstanding_amount' => $this->fromPaise($unpaidPaise),
                'status' => $ledgerStatus,
                'calculated_at' => $now,
                'settled_at' => $unpaidPaise === 0 ? $now : null,
                'metadata' => [
                    'commission_type' => $rule->commission_type,
                    'rule_scope' => $rule->partner_id ? 'partner' : ($rule->service_id ? 'service' : ($rule->category_id ? 'category' : 'global')),
                ],
            ];

            if ($existingLedger !== null) {
                $existingLedger->update($ledgerPayload);
                $ledger = $existingLedger->fresh();
            } else {
                $ledger = BookingCommissionLedger::query()->create(array_merge($ledgerPayload, [
                    'booking_id' => $lockedBooking->id,
                ]));
            }

            $txIdempotencyKey = "booking.{$lockedBooking->id}.commission";
            if (! PartnerWalletTransaction::query()->where('idempotency_key', $txIdempotencyKey)->exists()) {
                PartnerWalletTransaction::query()->create([
                    'wallet_account_id' => $account->id,
                    'partner_id' => $partnerId,
                    'transaction_type' => PartnerWalletTransaction::TYPE_COMMISSION_DEDUCTION,
                    'direction' => PartnerWalletTransaction::DIRECTION_DEBIT,
                    'amount' => $this->fromPaise($deductPaise),
                    'balance_before' => $this->fromPaise($walletBalancePaise),
                    'balance_after' => $this->fromPaise($newBalancePaise),
                    'reference_type' => BookingCommissionLedger::class,
                    'reference_id' => $ledger->id,
                    'idempotency_key' => $txIdempotencyKey,
                    'description' => "Platform commission for booking {$lockedBooking->booking_number}",
                    'metadata' => [
                        'booking_id' => $lockedBooking->id,
                        'commission_amount' => $this->fromPaise($commissionPaise),
                        'wallet_deducted' => $this->fromPaise($deductPaise),
                        'outstanding_added' => $this->fromPaise($unpaidPaise),
                        'outstanding_before' => $this->fromPaise($outstandingPaise),
                        'outstanding_after' => $this->fromPaise($newOutstandingPaise),
                    ],
                    'created_at' => $now,
                ]);
            }

            $this->activityLogger->log(
                action: 'wallet.commission_settled',
                summary: "Commission {$this->fromPaise($commissionPaise)} INR processed for booking [{$lockedBooking->booking_number}]",
                actor: $actor,
                subject: $ledger,
                newValues: [
                    'status' => $ledgerStatus,
                    'wallet_deducted' => $this->fromPaise($deductPaise),
                    'outstanding_added' => $this->fromPaise($unpaidPaise),
                ],
            );

            return $ledger;
        });
    }

    /**
     * Apply a verified (paid) wallet recharge: settle outstanding commission first, then credit remaining to wallet.
     */
    public function applyVerifiedRecharge(PartnerWalletRecharge $recharge, ?User $actor = null): PartnerWalletRecharge
    {
        return DB::transaction(function () use ($recharge, $actor): PartnerWalletRecharge {
            $lockedRecharge = PartnerWalletRecharge::query()
                ->whereKey($recharge->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRecharge->status !== PartnerWalletRecharge::STATUS_PAID || $lockedRecharge->verified_at === null) {
                throw ValidationException::withMessages([
                    'status' => 'Only verified paid recharges can be credited to the wallet.',
                ]);
            }

            $meta = is_array($lockedRecharge->metadata) ? $lockedRecharge->metadata : [];
            if (! empty($meta['applied_to_wallet'])) {
                return $lockedRecharge;
            }

            $partnerId = (int) $lockedRecharge->partner_id;
            $account = $this->lockOrCreateAccount($partnerId);

            $rechargePaise = $this->toPaise($lockedRecharge->amount);
            $walletPaise = $this->toPaise($account->balance);
            $outstandingPaise = $this->toPaise($account->outstanding_balance);

            $settleOutstandingPaise = min($outstandingPaise, $rechargePaise);
            $walletCreditPaise = max(0, $rechargePaise - $settleOutstandingPaise);

            $newOutstandingPaise = $outstandingPaise - $settleOutstandingPaise;
            $newWalletPaise = $walletPaise + $walletCreditPaise;

            $account->update([
                'balance' => $this->fromPaise($newWalletPaise),
                'outstanding_balance' => $this->fromPaise($newOutstandingPaise),
            ]);

            $now = now();

            if ($settleOutstandingPaise > 0) {
                $this->settleOpenCommissionLedgersFifo($partnerId, $settleOutstandingPaise, $now);

                $settleKey = "recharge.{$lockedRecharge->id}.outstanding_settlement";
                if (! PartnerWalletTransaction::query()->where('idempotency_key', $settleKey)->exists()) {
                    PartnerWalletTransaction::query()->create([
                        'wallet_account_id' => $account->id,
                        'partner_id' => $partnerId,
                        'transaction_type' => PartnerWalletTransaction::TYPE_OUTSTANDING_SETTLEMENT,
                        'direction' => PartnerWalletTransaction::DIRECTION_CREDIT,
                        'amount' => $this->fromPaise($settleOutstandingPaise),
                        'balance_before' => $this->fromPaise($walletPaise),
                        'balance_after' => $this->fromPaise($walletPaise),
                        'reference_type' => PartnerWalletRecharge::class,
                        'reference_id' => $lockedRecharge->id,
                        'idempotency_key' => $settleKey,
                        'description' => "Outstanding commission settled from recharge #{$lockedRecharge->id}",
                        'metadata' => [
                            'outstanding_before' => $this->fromPaise($outstandingPaise),
                            'outstanding_after' => $this->fromPaise($newOutstandingPaise),
                        ],
                        'created_at' => $now,
                    ]);
                }
            }

            if ($walletCreditPaise > 0) {
                $creditKey = "recharge.{$lockedRecharge->id}.wallet_credit";
                if (! PartnerWalletTransaction::query()->where('idempotency_key', $creditKey)->exists()) {
                    PartnerWalletTransaction::query()->create([
                        'wallet_account_id' => $account->id,
                        'partner_id' => $partnerId,
                        'transaction_type' => PartnerWalletTransaction::TYPE_WALLET_RECHARGE,
                        'direction' => PartnerWalletTransaction::DIRECTION_CREDIT,
                        'amount' => $this->fromPaise($walletCreditPaise),
                        'balance_before' => $this->fromPaise($walletPaise),
                        'balance_after' => $this->fromPaise($newWalletPaise),
                        'reference_type' => PartnerWalletRecharge::class,
                        'reference_id' => $lockedRecharge->id,
                        'idempotency_key' => $creditKey,
                        'description' => "Wallet recharge credited #{$lockedRecharge->id}",
                        'metadata' => ['recharge_total' => $this->fromPaise($rechargePaise)],
                        'created_at' => $now,
                    ]);
                }
            }

            $meta['applied_to_wallet'] = true;
            $meta['applied_at'] = $now->toIso8601String();
            $meta['outstanding_settled'] = $this->fromPaise($settleOutstandingPaise);
            $meta['wallet_credited'] = $this->fromPaise($walletCreditPaise);
            $lockedRecharge->update(['metadata' => $meta]);

            $this->activityLogger->log(
                action: 'wallet.recharge_applied',
                summary: "Applied verified recharge #{$lockedRecharge->id}: settled {$this->fromPaise($settleOutstandingPaise)}, credited {$this->fromPaise($walletCreditPaise)}",
                actor: $actor,
                subject: $lockedRecharge,
            );

            return $lockedRecharge->fresh();
        });
    }

    /**
     * Authorized Admin wallet credit or debit with mandatory reason and immutable audit ledger.
     */
    public function adminAdjustWallet(
        User $partner,
        string $adjustmentType,
        float $amount,
        string $reason,
        User $admin
    ): PartnerWalletTransaction {
        if (! $admin->can('payments.manage')) {
            throw new AuthorizationException('You do not have permission to adjust Partner wallet balances.');
        }

        if (! in_array($adjustmentType, [PartnerWalletTransaction::TYPE_ADMIN_CREDIT, PartnerWalletTransaction::TYPE_ADMIN_DEBIT], true)) {
            throw ValidationException::withMessages(['adjustment_type' => 'Adjustment type must be admin_credit or admin_debit.']);
        }

        $trimmedReason = trim($reason);
        if (mb_strlen($trimmedReason) < 5) {
            throw ValidationException::withMessages(['reason' => 'A detailed adjustment reason (min 5 characters) is required.']);
        }

        $amountPaise = $this->toPaise($amount);
        if ($amountPaise <= 0) {
            throw ValidationException::withMessages(['amount' => 'Adjustment amount must be greater than zero.']);
        }

        return DB::transaction(function () use ($partner, $adjustmentType, $amountPaise, $trimmedReason, $admin): PartnerWalletTransaction {
            $account = $this->lockOrCreateAccount($partner->id);
            $beforePaise = $this->toPaise($account->balance);

            if ($adjustmentType === PartnerWalletTransaction::TYPE_ADMIN_DEBIT && $amountPaise > $beforePaise) {
                throw ValidationException::withMessages([
                    'amount' => 'Debit adjustment cannot exceed the current wallet balance.',
                ]);
            }

            $afterPaise = $adjustmentType === PartnerWalletTransaction::TYPE_ADMIN_CREDIT
                ? $beforePaise + $amountPaise
                : $beforePaise - $amountPaise;

            $account->update(['balance' => $this->fromPaise($afterPaise)]);

            $tx = PartnerWalletTransaction::query()->create([
                'wallet_account_id' => $account->id,
                'partner_id' => $partner->id,
                'transaction_type' => $adjustmentType,
                'direction' => $adjustmentType === PartnerWalletTransaction::TYPE_ADMIN_CREDIT
                    ? PartnerWalletTransaction::DIRECTION_CREDIT
                    : PartnerWalletTransaction::DIRECTION_DEBIT,
                'amount' => $this->fromPaise($amountPaise),
                'balance_before' => $this->fromPaise($beforePaise),
                'balance_after' => $this->fromPaise($afterPaise),
                'reference_type' => User::class,
                'reference_id' => $admin->id,
                'idempotency_key' => 'admin.adj.'.Str::uuid()->toString(),
                'description' => "Admin {$adjustmentType}: {$trimmedReason}",
                'metadata' => [
                    'actor_id' => $admin->id,
                    'actor_name' => $admin->name,
                    'reason' => $trimmedReason,
                ],
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'wallet.admin_adjustment',
                summary: "Admin {$adjustmentType} of {$this->fromPaise($amountPaise)} INR for Partner #{$partner->id}",
                actor: $admin,
                subject: $tx,
                oldValues: ['balance' => $this->fromPaise($beforePaise)],
                newValues: ['balance' => $this->fromPaise($afterPaise), 'reason' => $trimmedReason],
            );

            return $tx;
        });
    }

    private function lockOrCreateAccount(int $partnerId): PartnerWalletAccount
    {
        $account = PartnerWalletAccount::query()
            ->where('partner_id', $partnerId)
            ->lockForUpdate()
            ->first();

        if ($account !== null) {
            return $account;
        }

        $created = $this->getOrCreateWalletAccount($partnerId);

        return PartnerWalletAccount::query()
            ->whereKey($created->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function settleOpenCommissionLedgersFifo(int $partnerId, int $availableToSettlePaise, \Illuminate\Support\Carbon $now): void
    {
        $remaining = $availableToSettlePaise;

        $openLedgers = BookingCommissionLedger::query()
            ->where('partner_id', $partnerId)
            ->whereIn('status', [
                BookingCommissionLedger::STATUS_OUTSTANDING,
                BookingCommissionLedger::STATUS_PARTIALLY_DEDUCTED,
            ])
            ->where('outstanding_amount', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($openLedgers as $ledger) {
            if ($remaining <= 0) {
                break;
            }

            $ledgerOutPaise = $this->toPaise($ledger->outstanding_amount);
            $payPaise = min($remaining, $ledgerOutPaise);
            $newOutPaise = $ledgerOutPaise - $payPaise;

            $ledger->update([
                'outstanding_amount' => $this->fromPaise($newOutPaise),
                'status' => $newOutPaise === 0
                    ? BookingCommissionLedger::STATUS_DEDUCTED
                    : BookingCommissionLedger::STATUS_PARTIALLY_DEDUCTED,
                'settled_at' => $newOutPaise === 0 ? $now : null,
            ]);

            $remaining -= $payPaise;
        }
    }

    private function alertAdminsMissingCommissionRule(Booking $booking): void
    {
        $adminIds = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin']))
            ->pluck('id')
            ->all();

        if ($adminIds !== []) {
            $now = now();
            $rows = array_map(fn (int $id): array => [
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\MissingCommissionRuleNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $id,
                'data' => json_encode([
                    'title' => "Missing Commission Rule ({$booking->booking_number})",
                    'message' => "Booking {$booking->booking_number} completed without an active commission rule. Configure a rule and retry settlement.",
                    'booking_id' => $booking->id,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ], $adminIds);

            DB::table('notifications')->insert($rows);
        }

        $this->activityLogger->log(
            action: 'commission.rule_missing',
            summary: "Booking [{$booking->booking_number}] completed with missing commission rule; settlement pending",
            subject: $booking,
        );
    }

    private function calculateCommissionPaise(int $bookingAmountPaise, CommissionRule $rule): int
    {
        if ($rule->commission_type === 'fixed') {
            $fixedPaise = $this->toPaise($rule->commission_value);

            return min($bookingAmountPaise, $fixedPaise);
        }

        $rateBasisPoints = (int) round((float) $rule->commission_value * 100);

        return (int) round(($bookingAmountPaise * $rateBasisPoints) / 10000);
    }

    /**
     * Inspect verified historical commission evidence for a completed legacy booking.
     *
     * @return array<string, mixed>
     */
    public function resolveLegacyCommissionEvidence(Booking $booking): array
    {
        $booking->loadMissing('service:id,category_id');

        $earning = MistriEarning::query()
            ->where('booking_id', $booking->id)
            ->where('status', '!=', 'reversed')
            ->latest('id')
            ->first();

        if ($earning && $earning->commission_rate_snapshot !== null && $earning->commission_amount !== null) {
            return [
                'has_verified_evidence' => true,
                'evidence_source' => 'mistri_earning_snapshot',
                'commission_rule_id' => $earning->commission_rule_id,
                'commission_type' => (string) ($earning->commission_type_snapshot ?: 'percentage'),
                'commission_rate' => (float) $earning->commission_rate_snapshot,
                'commission_amount' => (float) $earning->commission_amount,
                'summary' => "Verified MistriEarning #{$earning->id} snapshot ({$earning->commission_rate_snapshot}% / ₹{$earning->commission_amount})",
            ];
        }

        $effectiveAt = $booking->completed_at ?? $booking->created_at ?? now();
        $categoryId = $booking->service?->category_id;

        $historicalRule = CommissionRule::query()
            ->where('is_active', true)
            ->where('effective_from', '<=', $effectiveAt)
            ->where(function ($q) use ($booking, $categoryId): void {
                $q->where('partner_id', $booking->mistri_id)
                    ->orWhere(function ($q2) use ($booking): void {
                        $q2->whereNull('partner_id')->where('service_id', $booking->service_id);
                    })
                    ->orWhere(function ($q3) use ($categoryId): void {
                        $q3->whereNull('partner_id')->whereNull('service_id')->where('category_id', $categoryId);
                    })
                    ->orWhere(function ($q4): void {
                        $q4->whereNull('partner_id')->whereNull('service_id')->whereNull('category_id');
                    });
            })
            ->orderByRaw('CASE WHEN partner_id IS NOT NULL THEN 1 WHEN service_id IS NOT NULL THEN 2 WHEN category_id IS NOT NULL THEN 3 ELSE 4 END')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($historicalRule) {
            $bookingAmountPaise = $this->toPaise($booking->estimated_total_snapshot ?? '0.00');
            $commissionPaise = $this->calculateCommissionPaise($bookingAmountPaise, $historicalRule);

            return [
                'has_verified_evidence' => true,
                'evidence_source' => 'historical_commission_rule',
                'commission_rule_id' => $historicalRule->id,
                'commission_type' => (string) $historicalRule->commission_type,
                'commission_rate' => (float) $historicalRule->commission_value,
                'commission_amount' => (float) $this->fromPaise($commissionPaise),
                'summary' => "Historical CommissionRule #{$historicalRule->id} ({$historicalRule->commission_type}: {$historicalRule->commission_value})",
            ];
        }

        return [
            'has_verified_evidence' => false,
            'evidence_source' => null,
            'commission_rule_id' => null,
            'commission_type' => null,
            'commission_rate' => null,
            'commission_amount' => null,
            'summary' => 'No historical commission rule or booking-time snapshot found; Admin approval required.',
        ];
    }

    /**
     * Reconcile a completed legacy booking that is missing a BookingCommissionLedger.
     * Supports Case A (verified historical snapshot/rule) and Case B (explicit Admin approval).
     */
    public function reconcileLegacyBookingCommission(
        Booking $booking,
        ?User $actor = null,
        ?float $approvedRate = null,
        ?string $approvedType = null,
        ?string $reason = null,
    ): BookingCommissionLedger {
        return DB::transaction(function () use ($booking, $actor, $approvedRate, $approvedType, $reason): BookingCommissionLedger {
            $lockedBooking = Booking::query()
                ->with('service:id,category_id')
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBooking->status !== BookingStatus::Completed) {
                throw ValidationException::withMessages([
                    'status' => 'Only completed bookings can be reconciled for legacy commission.',
                ]);
            }

            if (! $lockedBooking->mistri_id) {
                throw ValidationException::withMessages([
                    'mistri_id' => 'Booking has no assigned Partner for commission reconciliation.',
                ]);
            }

            $hasCompletionOtp = BookingOtp::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('purpose', BookingOtp::PURPOSE_COMPLETE_JOB)
                ->exists();

            if ($hasCompletionOtp) {
                $hasConsumedCompletionOtp = BookingOtp::query()
                    ->where('booking_id', $lockedBooking->id)
                    ->where('purpose', BookingOtp::PURPOSE_COMPLETE_JOB)
                    ->whereNotNull('consumed_at')
                    ->exists();

                if (! $hasConsumedCompletionOtp) {
                    throw ValidationException::withMessages([
                        'otp' => 'Booking has unverified completion OTP records and does not qualify for reconciliation.',
                    ]);
                }
            }

            $existingLedger = BookingCommissionLedger::query()
                ->where('booking_id', $lockedBooking->id)
                ->lockForUpdate()
                ->first();

            if ($existingLedger !== null && $existingLedger->status !== BookingCommissionLedger::STATUS_RULE_MISSING) {
                return $existingLedger;
            }

            $evidence = $this->resolveLegacyCommissionEvidence($lockedBooking);
            $bookingAmountPaise = $this->toPaise($lockedBooking->estimated_total_snapshot ?? '0.00');

            if ($approvedRate !== null) {
                if (! $actor || ! $actor->can('payments.manage')) {
                    throw new AuthorizationException('You do not have permission to approve legacy commission reconciliation.');
                }

                $trimmedReason = trim((string) $reason);
                if (mb_strlen($trimmedReason) < 5) {
                    throw ValidationException::withMessages([
                        'reason' => 'An approval reason (min 5 characters) is required.',
                    ]);
                }

                $type = $approvedType ?: 'percentage';
                if (! in_array($type, ['percentage', 'fixed'], true)) {
                    throw ValidationException::withMessages([
                        'commission_type' => 'Commission type must be percentage or fixed.',
                    ]);
                }

                if ($approvedRate < 0 || ($type === 'percentage' && $approvedRate > 100)) {
                    throw ValidationException::withMessages([
                        'commission_rate' => 'Invalid approved commission rate.',
                    ]);
                }

                $ruleId = null;
                $rateValue = round($approvedRate, 2);
                $commissionPaise = $type === 'fixed'
                    ? min($bookingAmountPaise, $this->toPaise($rateValue))
                    : (int) round(($bookingAmountPaise * (int) round($rateValue * 100)) / 10000);
                $evidenceSource = 'admin_approved_rate';
            } elseif ($evidence['has_verified_evidence']) {
                $ruleId = $evidence['commission_rule_id'];
                $type = (string) $evidence['commission_type'];
                $rateValue = (float) $evidence['commission_rate'];
                $commissionPaise = $this->toPaise((string) $evidence['commission_amount']);
                $evidenceSource = (string) $evidence['evidence_source'];
                $trimmedReason = trim((string) ($reason ?: 'Verified historical commission snapshot reconciliation'));
            } else {
                throw ValidationException::withMessages([
                    'commission_rule' => 'No historical commission rule verified; explicit Admin approval is required.',
                ]);
            }

            $partnerId = (int) $lockedBooking->mistri_id;
            $account = $this->lockOrCreateAccount($partnerId);
            $walletBalancePaise = $this->toPaise($account->balance);
            $outstandingPaise = $this->toPaise($account->outstanding_balance);

            $deductPaise = min($walletBalancePaise, $commissionPaise);
            $unpaidPaise = max(0, $commissionPaise - $deductPaise);

            $newBalancePaise = $walletBalancePaise - $deductPaise;
            $newOutstandingPaise = $outstandingPaise + $unpaidPaise;

            $account->update([
                'balance' => $this->fromPaise($newBalancePaise),
                'outstanding_balance' => $this->fromPaise($newOutstandingPaise),
            ]);

            $ledgerStatus = match (true) {
                $unpaidPaise === 0 => BookingCommissionLedger::STATUS_DEDUCTED,
                $deductPaise > 0 => BookingCommissionLedger::STATUS_PARTIALLY_DEDUCTED,
                default => BookingCommissionLedger::STATUS_OUTSTANDING,
            };

            $now = now();
            $ledgerPayload = [
                'partner_id' => $partnerId,
                'commission_rule_id' => $ruleId,
                'booking_amount' => $this->fromPaise($bookingAmountPaise),
                'commission_rate' => $this->fromPaise($this->toPaise($rateValue)),
                'commission_amount' => $this->fromPaise($commissionPaise),
                'wallet_deducted_amount' => $this->fromPaise($deductPaise),
                'outstanding_amount' => $this->fromPaise($unpaidPaise),
                'status' => $ledgerStatus,
                'calculated_at' => $now,
                'settled_at' => $unpaidPaise === 0 ? $now : null,
                'metadata' => [
                    'legacy_reconciliation' => true,
                    'evidence_source' => $evidenceSource,
                    'commission_type' => $type,
                    'approved_by' => $actor?->id,
                    'approved_at' => $now->toIso8601String(),
                    'approval_reason' => $trimmedReason,
                ],
            ];

            if ($existingLedger !== null) {
                $existingLedger->update($ledgerPayload);
                $ledger = $existingLedger->fresh();
            } else {
                $ledger = BookingCommissionLedger::query()->create(array_merge($ledgerPayload, [
                    'booking_id' => $lockedBooking->id,
                ]));
            }

            $txIdempotencyKey = "legacy.commission.booking.{$lockedBooking->id}";
            if (! PartnerWalletTransaction::query()->where('idempotency_key', $txIdempotencyKey)->exists()) {
                PartnerWalletTransaction::query()->create([
                    'wallet_account_id' => $account->id,
                    'partner_id' => $partnerId,
                    'transaction_type' => PartnerWalletTransaction::TYPE_COMMISSION_DEDUCTION,
                    'direction' => PartnerWalletTransaction::DIRECTION_DEBIT,
                    'amount' => $this->fromPaise($deductPaise),
                    'balance_before' => $this->fromPaise($walletBalancePaise),
                    'balance_after' => $this->fromPaise($newBalancePaise),
                    'reference_type' => BookingCommissionLedger::class,
                    'reference_id' => $ledger->id,
                    'idempotency_key' => $txIdempotencyKey,
                    'description' => "Legacy commission reconciliation for {$lockedBooking->booking_number}",
                    'metadata' => [
                        'booking_id' => $lockedBooking->id,
                        'booking_number' => $lockedBooking->booking_number,
                        'evidence_source' => $evidenceSource,
                        'approved_by' => $actor?->id,
                        'reason' => $trimmedReason,
                    ],
                    'created_at' => $now,
                ]);
            }

            $this->activityLogger->log(
                action: 'wallet.legacy_commission_reconciled',
                summary: "Reconciled legacy commission for {$lockedBooking->booking_number}: ₹{$ledger->commission_amount} ({$ledgerStatus})",
                actor: $actor,
                subject: $ledger,
                newValues: [
                    'commission_amount' => $ledger->commission_amount,
                    'wallet_deducted_amount' => $ledger->wallet_deducted_amount,
                    'outstanding_amount' => $ledger->outstanding_amount,
                    'evidence_source' => $evidenceSource,
                ]
            );

            return $ledger;
        });
    }

    private function toPaise(string|float|int $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fromPaise(int $paise): string
    {
        return number_format($paise / 100, 2, '.', '');
    }
}
