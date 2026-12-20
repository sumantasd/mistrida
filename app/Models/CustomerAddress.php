<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = [
        'user_id',
        'label',
        'address_type',
        'recipient_name',
        'phone',
        'house_flat_building',
        'floor',
        'street_road',
        'area_locality',
        'address_line',
        'landmark',
        'additional_instructions',
        'door_image_path',
        'city',
        'state',
        'pincode',
        'city_id',
        'service_area_id',
        'latitude',
        'longitude',
        'is_gps_verified',
        'coverage_status',
        'is_default',
    ];

    protected $hidden = [
        'door_image_path',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_gps_verified' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cityModel(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function doorImageUrl(): ?string
    {
        if (! $this->door_image_path) {
            return null;
        }

        return route('customer.addresses.door-image', $this->id);
    }
}
