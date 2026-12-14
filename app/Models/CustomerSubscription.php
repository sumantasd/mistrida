<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerSubscription extends Model
{
    protected $fillable = [
        'subscription_number',
        'customer_id',
        'plan_id',
        'status',
        'price_snapshot',
        'billing_interval_snapshot',
        'duration_days_snapshot',
        'priority_access_snapshot',
        'exclusive_offers_snapshot',
        'special_support_snapshot',
        'booking_priority_snapshot',
        'activation_source',
        'manual_reason',
        'activated_by',
        'starts_at',
        'ends_at',
        'cancelled_at',
        'cancellation_reason',
        'expired_at',
        'renewed_from_id',
        'last_expiry_reminder_at',
    ];

    protected function casts(): array
    {
        return [
            'price_snapshot' => 'decimal:2',
            'duration_days_snapshot' => 'integer',
            'priority_access_snapshot' => 'boolean',
            'exclusive_offers_snapshot' => 'boolean',
            'special_support_snapshot' => 'boolean',
            'booking_priority_snapshot' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
            'last_expiry_reminder_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'customer_subscription_id')->latest('id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(SubscriptionHistory::class, 'customer_subscription_id')->latest('id');
    }

    public function isCurrentlyActive(): bool
    {
        return $this->status === 'active'
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function isPremium(): bool
    {
        return $this->isCurrentlyActive()
            && $this->billing_interval_snapshot !== 'free'
            && (
                $this->priority_access_snapshot
                || $this->exclusive_offers_snapshot
                || $this->special_support_snapshot
                || $this->booking_priority_snapshot
                || (float) $this->price_snapshot > 0
            );
    }
}
