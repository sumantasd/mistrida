<?php

namespace App\Models;

use App\Enums\DevicePlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDevice extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
        'device_id',
        'fcm_token',
        'fcm_token_hash',
        'device_name',
        'app_version',
        'last_active_at',
    ];

    protected $hidden = [
        'fcm_token',
        'fcm_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'last_active_at' => 'datetime',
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
}
