<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingCommissionLedger extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_RULE_MISSING = 'rule_missing';
    public const STATUS_PARTIALLY_DEDUCTED = 'partially_deducted';
    public const STATUS_DEDUCTED = 'deducted';
    public const STATUS_OUTSTANDING = 'outstanding';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'booking_id',
        'partner_id',
        'commission_rule_id',
        'booking_amount',
        'commission_rate',
        'commission_amount',
        'wallet_deducted_amount',
        'outstanding_amount',
        'status',
        'calculated_at',
        'settled_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'booking_amount' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'wallet_deducted_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'calculated_at' => 'datetime',
            'settled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function commissionRule(): BelongsTo
    {
        return $this->belongsTo(CommissionRule::class, 'commission_rule_id');
    }
}
