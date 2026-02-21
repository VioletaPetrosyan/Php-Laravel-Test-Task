<?php

namespace App\DTOs;

use App\Enums\CryptoCurrency;

readonly class WithdrawalDTO
{
    public function __construct(
        public int $userId,
        public CryptoCurrency $currency,
        public string $amount,
        public string $toAddress,
        public ?string $memo = null,
    ) {}
}
