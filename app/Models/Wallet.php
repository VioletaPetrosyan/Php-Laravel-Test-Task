<?php

namespace App\Models;

use App\Enums\CryptoCurrency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'currency',
        'address',
        'balance',
        'held_balance',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'currency' => CryptoCurrency::class,
            'balance' => 'decimal:18',
            'held_balance' => 'decimal:18',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function riskHolds(): HasMany
    {
        return $this->hasMany(RiskHold::class);
    }

    public function activeHolds(): HasMany
    {
        return $this->riskHolds()->where('is_released', false);
    }

    public function getAvailableBalanceAttribute(): string
    {
        return bcsub($this->balance, $this->held_balance, 18);
    }

    public function hasAvailableBalance(string $amount): bool
    {
        return bccomp($this->available_balance, $amount, 18) >= 0;
    }
}
