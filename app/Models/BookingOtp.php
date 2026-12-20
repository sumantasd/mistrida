<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingOtp extends Model
{
    public const PURPOSE_START_JOB = 'start_job';
    public const PURPOSE_COMPLETE_JOB = 'complete_job';

    protected $fillable = [
        'booking_id',
        'customer_id',
        'mistri_id',
        'purpose',
        'otp_hash',
        'customer_code_encrypted',
        'attempts',
        'max_attempts',
        'expires_at',
        'consumed_at',
        'invalidated_at',
    ];

    protected $hidden = [
        'otp_hash',
        'customer_code_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function mistri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mistri_id');
    }
}
