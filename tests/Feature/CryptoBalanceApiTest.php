<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use App\Enums\CryptoCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CryptoBalanceApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_deposit_endpoint(): void
    {
        $response = $this->postJson('/api/v1/transactions/deposit', [
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'amount' => '0.001',
            'tx_hash' => 'api_tx_001',
            'from_address' => '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            'confirmations' => 6,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'transaction_id', 'status', 'message']);
    }

    public function test_deposit_endpoint_validation(): void
    {
        $response = $this->postJson('/api/v1/transactions/deposit', []);

        $response->assertStatus(422);
    }

    public function test_withdraw_endpoint(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
            'held_balance' => '0',
        ]);

        $response = $this->postJson('/api/v1/transactions/withdraw', [
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'amount' => '0.01',
            'to_address' => '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);
    }

    public function test_withdraw_insufficient_balance(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '0.0001',
            'held_balance' => '0',
        ]);

        $response = $this->postJson('/api/v1/transactions/withdraw', [
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'amount' => '1.0',
            'to_address' => '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_balances_endpoint(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.5',
        ]);

        $response = $this->getJson("/api/v1/wallets/{$this->user->id}/balances");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');
    }

    public function test_wallet_endpoint(): void
    {
        $response = $this->getJson("/api/v1/wallets/{$this->user->id}/BTC");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.currency', 'BTC');
    }

    public function test_transaction_history_endpoint(): void
    {
        $response = $this->getJson("/api/v1/transactions/{$this->user->id}/history");

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_cancel_transaction_endpoint(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
            'held_balance' => '0',
        ]);

        $deposit = $this->postJson('/api/v1/transactions/deposit', [
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'amount' => '0.001',
            'tx_hash' => 'tx_cancel_test',
            'from_address' => '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            'confirmations' => 0,
        ]);

        $transactionId = $deposit->json('transaction_id');

        $response = $this->postJson("/api/v1/transactions/{$transactionId}/cancel", [
            'reason' => 'Test cancellation',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'cancelled');
    }

    public function test_risk_holds_endpoint(): void
    {
        $response = $this->getJson('/api/v1/risk-holds');

        $response->assertOk()
            ->assertJsonPath('success', true);
    }
}
