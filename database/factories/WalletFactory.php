<?php

namespace Database\Factories;

use App\Enums\CryptoCurrency;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    protected $model = Wallet::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'currency' => fake()->randomElement(CryptoCurrency::cases())->value,
            'address' => '0x' . fake()->sha256(),
            'balance' => '0',
            'held_balance' => '0',
            'is_active' => true,
        ];
    }

    public function withBalance(string $amount): static
    {
        return $this->state(fn () => ['balance' => $amount]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function btc(): static
    {
        return $this->state(fn () => ['currency' => CryptoCurrency::BTC->value]);
    }

    public function eth(): static
    {
        return $this->state(fn () => ['currency' => CryptoCurrency::ETH->value]);
    }

    public function usdt(): static
    {
        return $this->state(fn () => ['currency' => CryptoCurrency::USDT->value]);
    }
}
