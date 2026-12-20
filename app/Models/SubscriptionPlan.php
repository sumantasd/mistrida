<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionPlan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'user_type',
        'description',
        'billing_interval',
        'price',
        'duration_days',
        'benefits',
        'priority_access',
        'exclusive_offers',
        'special_support',
        'booking_priority',
        'featured_badge',
        'premium_badge',
        'profile_visibility_boost',
        'search_priority',
        'is_free_default',
        'is_featured_plan',
        'is_active',
        'display_order',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_days' => 'integer',
            'benefits' => 'array',
            'priority_access' => 'boolean',
            'exclusive_offers' => 'boolean',
            'special_support' => 'boolean',
            'booking_priority' => 'boolean',
            'featured_badge' => 'boolean',
            'premium_badge' => 'boolean',
            'profile_visibility_boost' => 'boolean',
            'search_priority' => 'boolean',
            'is_free_default' => 'boolean',
            'is_featured_plan' => 'boolean',
            'is_active' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    public function scopeForCustomer($query)
    {
        return $query->where('user_type', 'customer');
    }

    public function scopeForPartner($query)
    {
        return $query->where('user_type', 'partner');
    }

    public function partnerSubscriptions(): HasMany
    {
        return $this->hasMany(PartnerSubscription::class, 'plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(CustomerSubscription::class, 'plan_id');
    }
}
