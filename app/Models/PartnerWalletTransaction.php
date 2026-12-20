<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class PartnerWalletTransaction extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_WALLET_RECHARGE = 'wallet_recharge';
    public const TYPE_COMMISSION_DEDUCTION = 'commission_deduction';
    public const TYPE_OUTSTANDING_SETTLEMENT = 'outstanding_settlement';
    public const TYPE_REFUND = 'refund';
    public const TYPE_ADMIN_CREDIT = 'admin_credit';
    public const TYPE_ADMIN_DEBIT = 'admin_debit';
    public const TYPE_ADJUSTMENT = 'adjustment';

    public const DIRECTION_CREDIT = 'credit';
    public const DIRECTION_DEBIT = 'debit';

    protected $fillable = [
        'wallet_account_id',
        'partner_id',
        'transaction_type',
        'direction',
        'amount',
        'balance_before',
        'balance_after',
        'reference_type',
        'reference_id',
        'idempotency_key',
        'description',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Partner wallet ledger transactions are immutable and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Partner wallet ledger transactions are immutable and cannot be deleted.');
        });
    }

    public function walletAccount(): BelongsTo
    {
        return $this->belongsTo(PartnerWalletAccount::class, 'wallet_account_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
