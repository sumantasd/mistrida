<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MistriEarning extends Model
{
    protected $fillable = [
        'booking_id',
        'payment_id',
        'mistri_id',
        'commission_rule_id',
        'gross_amount',
        'commission_type_snapshot',
        'commission_rate_snapshot',
        'commission_amount',
        'net_amount',
        'status',
        'payout_id',
        'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'commission_rate_snapshot' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'calculated_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function mistri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mistri_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(MistriPayout::class, 'payout_id');
    }
}
