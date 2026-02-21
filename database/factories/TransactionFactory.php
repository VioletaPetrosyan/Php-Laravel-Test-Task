<?php

namespace Database\Factories;

use App\Enums\CryptoCurrency;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    public function definition(): array
    {
        return [
            'wallet_id' => Wallet::factory(),
            'user_id' => User::factory(),
            'uuid' => Str::uuid()->toString(),
            'type' => TransactionType::Deposit,
            'status' => TransactionStatus::Completed,
            'currency' => CryptoCurrency::BTC->value,
            'amount' => '0.01',
            'fee' => '0',
            'net_amount' => '0.01',
            'balance_before' => '0',
            'balance_after' => '0.01',
            'confirmations' => 6,
            'required_confirmations' => 1,
        ];
    }
}
