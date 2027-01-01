<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class IntegrationSetting extends Model
{
    protected $fillable = [
        'category',
        'provider_key',
        'is_enabled',
        'is_default',
        'public_config',
        'encrypted_credentials',
        'updated_by',
    ];

    protected $hidden = [
        'encrypted_credentials',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_default' => 'boolean',
            'public_config' => 'array',
            'encrypted_credentials' => 'encrypted:array',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Safely decrypt and return stored credentials without leaking ciphertext or crashing on DecryptException.
     *
     * @return array{credentials: array<string, mixed>, unreadable: bool}
     */
    public function readCredentialsSafely(): array
    {
        try {
            $creds = $this->encrypted_credentials;

            return [
                'credentials' => is_array($creds) ? $creds : [],
                'unreadable' => false,
            ];
        } catch (DecryptException) {
            Log::warning('IntegrationSetting encrypted credentials could not be decrypted and require reconfiguration.', [
                'integration_setting_id' => $this->id,
                'provider_key' => $this->provider_key,
            ]);

            return ['credentials' => [], 'unreadable' => true];
        }
    }

    /**
     * Replace unreadable encrypted credentials directly in the database so Eloquent dirty-checking
     * does not attempt to decrypt the unreadable original ciphertext.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function replaceUnreadableCredentials(array $credentials): void
    {
        DB::table($this->getTable())
            ->where('id', $this->id)
            ->update([
                'encrypted_credentials' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)),
            ]);
    }
}
