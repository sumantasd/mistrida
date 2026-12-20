<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerSubscription extends Model
{
    protected $fillable = [
        'subscription_number',
        'partner_id',
        'plan_id',
        'status',
        'price_snapshot',
        'billing_interval_snapshot',
        'duration_days_snapshot',
        'featured_badge_snapshot',
        'premium_badge_snapshot',
        'profile_visibility_boost_snapshot',
        'search_priority_snapshot',
        'booking_priority_snapshot',
        'activation_source',
        'manual_reason',
        'activated_by',
        'deactivated_by',
        'starts_at',
        'ends_at',
        'auto_renew',
        'deactivated_at',
        'deactivation_reason',
        'expired_at',
        'renewed_from_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'price_snapshot' => 'decimal:2',
            'duration_days_snapshot' => 'integer',
            'featured_badge_snapshot' => 'boolean',
            'premium_badge_snapshot' => 'boolean',
            'profile_visibility_boost_snapshot' => 'boolean',
            'search_priority_snapshot' => 'boolean',
            'booking_priority_snapshot' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'auto_renew' => 'boolean',
            'deactivated_at' => 'datetime',
            'expired_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function deactivatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'partner_subscription_id')->latest('id');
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
                $this->featured_badge_snapshot
                || $this->premium_badge_snapshot
                || $this->profile_visibility_boost_snapshot
                || $this->search_priority_snapshot
                || $this->booking_priority_snapshot
                || (float) $this->price_snapshot > 0
            );
    }

    public function remainingDays(): int
    {
        if (! $this->isCurrentlyActive() || $this->ends_at === null) {
            return 0;
        }

        return max(0, (int) now()->startOfDay()->diffInDays($this->ends_at->copy()->startOfDay(), false));
    }
}
