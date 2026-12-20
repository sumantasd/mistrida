<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'booking_number',
        'customer_id',
        'customer_address_id',
        'mistri_id',
        'service_id',
        'service_area_id',
        'customer_latitude',
        'customer_longitude',
        'distance_km_snapshot',
        'is_out_of_area',
        'offer_id',
        'status',
        'is_priority_booking',
        'scheduled_date',
        'scheduled_time',
        'estimated_duration_mins',
        'address_snapshot',
        'problem_description',
        'service_name_snapshot',
        'pricing_type_snapshot',
        'service_base_price_snapshot',
        'inspection_fee_snapshot',
        'addons_total_snapshot',
        'coupon_code_snapshot',
        'discount_amount_snapshot',
        'estimated_total_snapshot',
        'request_expires_at',
        'accepted_at',
        'confirmed_at',
        'journey_started_at',
        'arrived_at',
        'started_at',
        'completion_requested_at',
        'completed_at',
        'cancelled_at',
        'rejected_at',
        'expired_at',
        'cancellation_reason',
        'rejection_reason',
        'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'scheduled_date' => 'date',
            'address_snapshot' => 'array',
            'service_base_price_snapshot' => 'decimal:2',
            'inspection_fee_snapshot' => 'decimal:2',
            'addons_total_snapshot' => 'decimal:2',
            'estimated_total_snapshot' => 'decimal:2',
            'customer_latitude' => 'decimal:7',
            'customer_longitude' => 'decimal:7',
            'distance_km_snapshot' => 'decimal:2',
            'is_out_of_area' => 'boolean',
            'estimated_duration_mins' => 'integer',
            'request_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'journey_started_at' => 'datetime',
            'arrived_at' => 'datetime',
            'started_at' => 'datetime',
            'completion_requested_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rejected_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function customerAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'customer_address_id');
    }

    public function mistri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mistri_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(BookingAddon::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(BookingAttachment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->latest('id');
    }

    public function reassignments(): HasMany
    {
        return $this->hasMany(BookingReassignment::class)->latest('id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function otps(): HasMany
    {
        return $this->hasMany(BookingOtp::class);
    }

    public function commissionLedger(): HasOne
    {
        return $this->hasOne(BookingCommissionLedger::class, 'booking_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'booking_id');
    }

    public function hasValidGpsCoordinates(): bool
    {
        if ($this->customer_latitude === null || $this->customer_longitude === null) {
            return false;
        }

        $lat = (float) $this->customer_latitude;
        $lng = (float) $this->customer_longitude;

        if ($lat === 0.0 && $lng === 0.0) {
            return false;
        }

        return $lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0;
    }

    public function externalDirectionsUrl(): ?string
    {
        if (! $this->hasValidGpsCoordinates()) {
            return null;
        }

        $destination = rawurlencode(sprintf('%.7f,%.7f', (float) $this->customer_latitude, (float) $this->customer_longitude));

        return "https://www.google.com/maps/dir/?api=1&destination={$destination}&travelmode=driving";
    }
}
