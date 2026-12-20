<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PartnerWalletRecharge extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'wallet_account_id',
        'partner_id',
        'amount',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'idempotency_key',
        'status',
        'verified_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'verified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function walletAccount(): BelongsTo
    {
        return $this->belongsTo(PartnerWalletAccount::class, 'wallet_account_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'partner_wallet_recharge_id');
    }
}
