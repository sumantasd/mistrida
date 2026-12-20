<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MistriBankAccount extends Model
{
    protected $fillable = [
        'mistri_profile_id',
        'account_holder_name',
        'bank_name',
        'account_number_encrypted',
        'account_number_masked',
        'ifsc_code',
        'account_type',
        'upi_id',
        'is_verified',
    ];

    /**
     * Never expose encrypted raw account numbers in serialized responses or logs.
     *
     * @var list<string>
     */
    protected $hidden = [
        'account_number_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'is_verified' => 'boolean',
        ];
    }

    public function mistriProfile(): BelongsTo
    {
        return $this->belongsTo(MistriProfile::class);
    }

    public static function maskAccountNumber(string $rawNumber): string
    {
        $digits = preg_replace('/\s+/', '', trim($rawNumber)) ?? '';
        $len = strlen($digits);
        if ($len <= 4) {
            return str_repeat('*', max(4, $len));
        }

        return str_repeat('*', $len - 4).substr($digits, -4);
    }
}
