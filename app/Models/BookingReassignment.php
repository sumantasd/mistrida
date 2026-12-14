<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingReassignment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'booking_id',
        'from_mistri_id',
        'to_mistri_id',
        'reassigned_by',
        'customer_consent_recorded',
        'customer_consent_at',
        'consent_method',
        'consent_notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'customer_consent_recorded' => 'boolean',
            'customer_consent_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function fromMistri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_mistri_id');
    }

    public function toMistri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_mistri_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reassigned_by');
    }
}
