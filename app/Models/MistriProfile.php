<?php

namespace App\Models;

use App\Enums\MistriVerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MistriProfile extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'verification_status' => 'pending',
    ];

    protected $fillable = [
        'user_id',
        'provider_code',
        'bio',
        'experience_years',
        'service_area_summary',
        'verification_status',
        'verified_by',
        'verified_at',
        'is_available',
        'current_latitude',
        'current_longitude',
        'avg_rating',
        'total_reviews',
        'total_jobs_completed',
        'completion_rate',
        'response_rate',
    ];

    protected function casts(): array
    {
        return [
            'experience_years' => 'integer',
            'verification_status' => MistriVerificationStatus::class,
            'verified_at' => 'datetime',
            'is_available' => 'boolean',
            'current_latitude' => 'decimal:7',
            'current_longitude' => 'decimal:7',
            'avg_rating' => 'decimal:2',
            'total_reviews' => 'integer',
            'total_jobs_completed' => 'integer',
            'completion_rate' => 'decimal:2',
            'response_rate' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isVerified(): bool
    {
        return $this->verification_status === MistriVerificationStatus::Verified;
    }
}
