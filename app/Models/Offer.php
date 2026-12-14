<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Offer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'code',
        'description',
        'offer_type',
        'discount_value',
        'min_booking_amount',
        'max_discount_amount',
        'starts_at',
        'expires_at',
        'usage_limit',
        'per_customer_limit',
        'redemption_count',
        'applicable_category_ids',
        'applicable_service_ids',
        'is_active',
        'is_premium_only',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'min_booking_amount' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'usage_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'redemption_count' => 'integer',
            'applicable_category_ids' => 'array',
            'applicable_service_ids' => 'array',
            'is_active' => 'boolean',
            'is_premium_only' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(OfferRedemption::class)->latest('id');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(MarketingCampaign::class);
    }
}
