<?php

namespace App\Models;

use App\Enums\CryptoCurrency;
use App\Enums\RiskLevel;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'wallet_id',
        'user_id',
        'uuid',
        'type',
        'status',
        'currency',
        'amount',
        'fee',
        'net_amount',
        'balance_before',
        'balance_after',
        'tx_hash',
        'from_address',
        'to_address',
        'confirmations',
        'required_confirmations',
        'risk_level',
        'metadata',
        'failure_reason',
        'confirmed_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'currency' => CryptoCurrency::class,
            'risk_level' => RiskLevel::class,
            'amount' => 'decimal:18',
            'fee' => 'decimal:18',
            'net_amount' => 'decimal:18',
            'balance_before' => 'decimal:18',
            'balance_after' => 'decimal:18',
            'confirmations' => 'integer',
            'required_confirmations' => 'integer',
            'metadata' => 'array',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function riskHolds(): HasMany
    {
        return $this->hasMany(RiskHold::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmations >= $this->required_confirmations;
    }

    public function isPending(): bool
    {
        return !$this->status->isFinal();
    }
}
