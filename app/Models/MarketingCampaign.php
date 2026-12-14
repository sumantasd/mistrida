<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingCampaign extends Model
{
    protected $fillable = [
        'name',
        'description',
        'campaign_type',
        'offer_id',
        'target_audience',
        'target_user_ids',
        'status',
        'starts_at',
        'ends_at',
        'notifications_sent_count',
        'last_dispatched_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'target_user_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'notifications_sent_count' => 'integer',
            'last_dispatched_at' => 'datetime',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
