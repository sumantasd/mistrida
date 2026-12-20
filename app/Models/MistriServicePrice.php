<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MistriServicePrice extends Model
{
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PENDING = 'pending';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_REMOVED = 'removed';

    protected $fillable = [
        'mistri_profile_id',
        'service_id',
        'price',
        'pricing_type',
        'is_active',
        'status',
        'status_reason',
        'disabled_at',
        'disabled_by',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'disabled_at' => 'datetime',
        ];
    }

    public function mistriProfile(): BelongsTo
    {
        return $this->belongsTo(MistriProfile::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function disabledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disabled_by');
    }

    public function effectiveStatus(): string
    {
        if (in_array($this->status, [self::STATUS_PENDING, self::STATUS_DISABLED, self::STATUS_REMOVED], true)) {
            return $this->status;
        }

        return $this->is_active ? self::STATUS_APPROVED : self::STATUS_DISABLED;
    }
}
