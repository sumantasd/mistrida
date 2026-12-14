<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePricingHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'service_id',
        'changed_by',
        'old_pricing_type',
        'new_pricing_type',
        'old_base_price',
        'new_base_price',
        'old_min_price',
        'new_min_price',
        'old_max_price',
        'new_max_price',
        'old_inspection_fee',
        'new_inspection_fee',
        'is_active',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_base_price' => 'decimal:2',
            'new_base_price' => 'decimal:2',
            'old_min_price' => 'decimal:2',
            'new_min_price' => 'decimal:2',
            'old_max_price' => 'decimal:2',
            'new_max_price' => 'decimal:2',
            'old_inspection_fee' => 'decimal:2',
            'new_inspection_fee' => 'decimal:2',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
