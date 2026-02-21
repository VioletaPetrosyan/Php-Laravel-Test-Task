<?php

namespace App\Exceptions;

use RuntimeException;

class CryptoBalanceException extends RuntimeException
{
    public static function insufficientBalance(string $available, string $required): self
    {
        return new self(
            "Insufficient balance: available {$available}, required {$required}"
        );
    }

    public static function walletNotFound(int $userId, string $currency): self
    {
        return new self(
            "Wallet not found for user {$userId}, currency {$currency}"
        );
    }

    public static function walletInactive(int $walletId): self
    {
        return new self("Wallet {$walletId} is inactive");
    }

    public static function duplicateTransaction(string $txHash): self
    {
        return new self("Duplicate transaction: {$txHash}");
    }

    public static function withdrawalBelowMinimum(string $amount, string $minimum): self
    {
        return new self(
            "Withdrawal amount {$amount} is below minimum {$minimum}"
        );
    }

    public static function transactionAlreadyFinal(int $transactionId, string $status): self
    {
        return new self(
            "Transaction {$transactionId} is already in final state: {$status}"
        );
    }
}
