<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Review extends Model
{
    protected $fillable = [
        'booking_id',
        'customer_id',
        'mistri_id',
        'service_id',
        'rating',
        'comment',
        'dimensions',
        'status',
        'is_featured_testimonial',
        'testimonial_order',
        'moderation_reason',
        'moderated_by',
        'moderated_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'dimensions' => 'array',
            'is_featured_testimonial' => 'boolean',
            'testimonial_order' => 'integer',
            'moderated_at' => 'datetime',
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

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function moderationLogs(): HasMany
    {
        return $this->hasMany(ReviewModerationLog::class)->latest('id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ReviewImage::class)->orderBy('sort_order')->orderBy('id');
    }
}
