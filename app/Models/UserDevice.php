<?php

namespace App\Models;

use App\Enums\DevicePlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDevice extends Model
{
    protected $fillable = [
        'user_id',
        'app_type',
        'platform',
        'device_id',
        'fcm_token',
        'fcm_token_hash',
        'device_name',
        'app_version',
        'is_active',
        'last_active_at',
        'first_opened_at',
        'welcome_scheduled_at',
        'welcome_sent_at',
        'last_token_updated_at',
        'last_notified_at',
        'revoked_at',
        'revocation_reason',
    ];

    protected $hidden = [
        'fcm_token',
        'fcm_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'is_active' => 'boolean',
            'last_active_at' => 'datetime',
            'first_opened_at' => 'datetime',
            'welcome_scheduled_at' => 'datetime',
            'welcome_sent_at' => 'datetime',
            'last_token_updated_at' => 'datetime',
            'last_notified_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (UserDevice $device): void {
            $device->fcm_token_hash = filled($device->fcm_token)
                ? hash('sha256', (string) $device->fcm_token)
                : null;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAnonymous(): bool
    {
        return $this->user_id === null;
    }
}
