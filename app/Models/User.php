<?php

namespace App\Models;

use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected string $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'firebase_uid',
        'email_verified_at',
        'phone_verified_at',
        'password',
        'status',
        'avatar_path',
        'preferred_city_id',
        'preferred_service_area_id',
        'preferred_location_label',
        'preferred_latitude',
        'preferred_longitude',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'preferred_latitude' => 'decimal:7',
            'preferred_longitude' => 'decimal:7',
        ];
    }

    public function preferredCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'preferred_city_id');
    }

    public function preferredServiceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class, 'preferred_service_area_id');
    }

    public function customerProfile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    public function mistriProfile(): HasOne
    {
        return $this->hasOne(MistriProfile::class);
    }

    public function customerBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'customer_id');
    }

    public function mistriBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'mistri_id');
    }

    public function walletAccount(): HasOne
    {
        return $this->hasOne(PartnerWalletAccount::class, 'partner_id');
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(PartnerWalletTransaction::class, 'partner_id');
    }

    public function walletRecharges(): HasMany
    {
        return $this->hasMany(PartnerWalletRecharge::class, 'partner_id');
    }

    public function bookingCommissionLedgers(): HasMany
    {
        return $this->hasMany(BookingCommissionLedger::class, 'partner_id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    public function otpVerifications(): HasMany
    {
        return $this->hasMany(OtpVerification::class);
    }

    public function authAuditLogs(): HasMany
    {
        return $this->hasMany(AuthAuditLog::class);
    }

    public function customerSubscriptions(): HasMany
    {
        return $this->hasMany(CustomerSubscription::class, 'customer_id');
    }

    public function partnerSubscriptions(): HasMany
    {
        return $this->hasMany(PartnerSubscription::class, 'partner_id');
    }

    public function activeCustomerSubscription(): ?CustomerSubscription
    {
        return $this->customerSubscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where(function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->latest('ends_at')
            ->latest('id')
            ->first();
    }

    public function activePartnerSubscription(): ?PartnerSubscription
    {
        return $this->partnerSubscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where(function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->latest('ends_at')
            ->latest('id')
            ->first();
    }

    public function avatarUrl(): ?string
    {
        return \App\Support\CustomerAvatar::url($this);
    }
}
