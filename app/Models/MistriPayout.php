<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MistriPayout extends Model
{
    protected $fillable = [
        'payout_number',
        'mistri_id',
        'amount',
        'status',
        'payout_method',
        'payout_account_masked',
        'manual_reference',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'processed_by',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function mistri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mistri_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(MistriEarning::class, 'payout_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PayoutTransaction::class, 'mistri_payout_id')->latest('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
