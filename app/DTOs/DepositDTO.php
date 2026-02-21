<?php

namespace App\DTOs;

use App\Enums\CryptoCurrency;

readonly class DepositDTO
{
    public function __construct(
        public int $userId,
        public CryptoCurrency $currency,
        public string $amount,
        public string $txHash,
        public string $fromAddress,
        public int $confirmations = 0,
    ) {}
}
