<?php

namespace App\DTOs;

use App\Enums\TransactionStatus;

readonly class TransactionResultDTO
{
    public function __construct(
        public bool $success,
        public ?int $transactionId,
        public TransactionStatus $status,
        public string $message,
        public ?string $availableBalance = null,
    ) {}

    public function toArray(): array
    {
        return array_filter([
            'success' => $this->success,
            'transaction_id' => $this->transactionId,
            'status' => $this->status->value,
            'message' => $this->message,
            'available_balance' => $this->availableBalance,
        ], fn ($v) => $v !== null);
    }
}
