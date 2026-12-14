<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationSettingHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'integration_setting_id',
        'provider_key',
        'version',
        'environment',
        'is_enabled',
        'is_active',
        'public_config',
        'encrypted_credentials',
        'connection_test_status',
        'connection_test_message',
        'action',
        'updated_by',
        'created_at',
    ];

    protected $hidden = [
        'encrypted_credentials',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_active' => 'boolean',
            'public_config' => 'array',
            'encrypted_credentials' => 'encrypted:array',
            'created_at' => 'datetime',
        ];
    }

    public function integrationSetting(): BelongsTo
    {
        return $this->belongsTo(IntegrationSetting::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
