<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerWalletAccount extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'partner_id',
        'balance',
        'outstanding_balance',
        'currency',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'outstanding_balance' => 'decimal:2',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PartnerWalletTransaction::class, 'wallet_account_id');
    }

    public function recharges(): HasMany
    {
        return $this->hasMany(PartnerWalletRecharge::class, 'wallet_account_id');
    }
}
