<?php

namespace App\Models;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Support\MistriAvatar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MistriProfile extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'verification_status' => 'pending',
        'is_available' => true,
    ];

    protected $fillable = [
        'user_id',
        'provider_code',
        'gender',
        'bio',
        'experience_years',
        'service_area_summary',
        'verification_status',
        'verified_by',
        'verified_at',
        'kyc_rejection_reason',
        'kyc_submitted_at',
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
            'kyc_submitted_at' => 'datetime',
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

    public function documents(): HasMany
    {
        return $this->hasMany(MistriDocument::class)->latest('id');
    }

    public function verificationLogs(): HasMany
    {
        return $this->hasMany(MistriVerificationLog::class)->latest('id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ServiceCategory::class, 'mistri_categories')
            ->withPivot(['is_active'])
            ->withTimestamps();
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'mistri_skills')
            ->withPivot(['proficiency_level', 'experience_years', 'is_verified_claim'])
            ->withTimestamps();
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(MistriAvailability::class)
            ->orderBy('day_of_week')
            ->orderBy('start_time');
    }

    public function unavailableDates(): HasMany
    {
        return $this->hasMany(MistriUnavailableDate::class)->orderByDesc('start_date');
    }

    public function serviceAreas(): BelongsToMany
    {
        return $this->belongsToMany(ServiceArea::class, 'mistri_service_areas')
            ->withPivot(['radius_km', 'is_primary'])
            ->withTimestamps();
    }

    public function servicePrices(): HasMany
    {
        return $this->hasMany(MistriServicePrice::class);
    }

    public function isVerified(): bool
    {
        return $this->verification_status === MistriVerificationStatus::Verified;
    }

    public function canAcceptJobs(): bool
    {
        return $this->isVerified() && $this->user?->status === UserStatus::Active;
    }

    public function avatarUrl(): string
    {
        return MistriAvatar::url($this->gender);
    }
}
