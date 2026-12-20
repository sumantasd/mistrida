<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    protected $fillable = [
        'payment_number',
        'payment_purpose',
        'booking_id',
        'customer_subscription_id',
        'partner_subscription_id',
        'partner_wallet_recharge_id',
        'customer_id',
        'mistri_id',
        'payment_method',
        'status',
        'amount',
        'refunded_amount',
        'currency',
        'gateway_key',
        'gateway_order_id',
        'gateway_payment_id',
        'gateway_session_id',
        'gateway_environment',
        'gateway_status',
        'checkout_url',
        'reference_number',
        'confirmed_by',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customerSubscription(): BelongsTo
    {
        return $this->belongsTo(CustomerSubscription::class, 'customer_subscription_id');
    }

    public function partnerSubscription(): BelongsTo
    {
        return $this->belongsTo(PartnerSubscription::class, 'partner_subscription_id');
    }

    public function partnerWalletRecharge(): BelongsTo
    {
        return $this->belongsTo(PartnerWalletRecharge::class, 'partner_wallet_recharge_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function mistri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mistri_id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class)->latest('id');
    }

    public function earning(): HasOne
    {
        return $this->hasOne(MistriEarning::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->latest('id');
    }
}
