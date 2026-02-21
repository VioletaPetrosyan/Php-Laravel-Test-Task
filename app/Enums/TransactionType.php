<?php

namespace App\Enums;

enum TransactionType: string
{
    case Deposit = 'deposit';
    case Withdrawal = 'withdrawal';
    case Payment = 'payment';
    case Fee = 'fee';
    case Refund = 'refund';

    public function isCredit(): bool
    {
        return match ($this) {
            self::Deposit, self::Refund => true,
            default => false,
        };
    }

    public function isDebit(): bool
    {
        return !$this->isCredit();
    }
}
