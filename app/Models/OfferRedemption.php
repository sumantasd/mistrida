<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferRedemption extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'offer_id',
        'customer_id',
        'booking_id',
        'coupon_code_snapshot',
        'offer_type_snapshot',
        'discount_value_snapshot',
        'original_amount',
        'discount_amount',
        'final_amount',
        'status',
        'released_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'discount_value_snapshot' => 'decimal:2',
            'original_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'final_amount' => 'decimal:2',
            'released_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
