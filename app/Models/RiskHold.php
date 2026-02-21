<?php

namespace App\Models;

use App\Enums\RiskLevel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskHold extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_id',
        'wallet_id',
        'amount',
        'reason',
        'risk_level',
        'is_released',
        'hold_until',
        'released_at',
        'released_by',
    ];

    protected function casts(): array
    {
        return [
            'risk_level' => RiskLevel::class,
            'amount' => 'decimal:18',
            'is_released' => 'boolean',
            'hold_until' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function isExpired(): bool
    {
        return $this->hold_until && now()->greaterThan($this->hold_until);
    }

    public function canRelease(): bool
    {
        return !$this->is_released && ($this->isExpired() || $this->transaction->isConfirmed());
    }
}
