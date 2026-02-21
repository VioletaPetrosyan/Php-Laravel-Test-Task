<?php

namespace Tests\Feature;

use App\DTOs\DepositDTO;
use App\DTOs\WithdrawalDTO;
use App\Enums\CryptoCurrency;
use App\Enums\TransactionStatus;
use App\Exceptions\CryptoBalanceException;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CryptoBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CryptoBalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private CryptoBalanceService $service;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CryptoBalanceService::class);
        $this->user = User::factory()->create();
    }

    public function test_creates_wallet_on_first_deposit(): void
    {
        $this->assertDatabaseMissing('wallets', ['user_id' => $this->user->id]);

        $result = $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.01',
            txHash: 'tx_hash_001',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 6,
        ));

        $this->assertTrue($result->success);
        $this->assertDatabaseHas('wallets', [
            'user_id' => $this->user->id,
            'currency' => 'BTC',
        ]);
    }

    public function test_low_risk_deposit_credited_immediately(): void
    {
        $result = $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.001',
            txHash: 'tx_low_risk_001',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 6,
        ));

        $this->assertTrue($result->success);
        $this->assertEquals(TransactionStatus::Completed, $result->status);

        $wallet = Wallet::where('user_id', $this->user->id)->where('currency', 'BTC')->first();
        $this->assertEquals(0, bccomp($wallet->balance, '0.001', 18));
        $this->assertEquals(0, bccomp($wallet->held_balance, '0', 18));
    }

    public function test_deposit_with_low_confirmations_goes_to_confirming(): void
    {
        $result = $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.001',
            txHash: 'tx_low_confirm_001',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 0,
        ));

        $this->assertTrue($result->success);
        $this->assertEquals(TransactionStatus::Confirming, $result->status);
    }

    public function test_duplicate_tx_hash_rejected(): void
    {
        $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.01',
            txHash: 'duplicate_tx_hash',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 6,
        ));

        $this->expectException(CryptoBalanceException::class);
        $this->expectExceptionMessage('Duplicate transaction');

        $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.01',
            txHash: 'duplicate_tx_hash',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 6,
        ));
    }

    public function test_confirm_deposit_updates_status(): void
    {
        $deposit = $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.001',
            txHash: 'tx_to_confirm',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 0,
        ));

        $this->assertEquals(TransactionStatus::Confirming, $deposit->status);

        $confirmed = $this->service->confirmDeposit($deposit->transactionId, 6);

        $this->assertTrue($confirmed->success);
        $this->assertEquals(TransactionStatus::Completed, $confirmed->status);
    }

    public function test_withdrawal_deducts_balance_and_fee(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
            'held_balance' => '0',
        ]);

        $result = $this->service->withdraw(new WithdrawalDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.1',
            toAddress: '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ));

        $this->assertTrue($result->success);

        $wallet = Wallet::where('user_id', $this->user->id)->where('currency', 'BTC')->first();
        $expectedBalance = bcsub('1.0', bcadd('0.1', CryptoCurrency::BTC->networkFee(), 18), 18);
        $this->assertEquals(0, bccomp($wallet->balance, $expectedBalance, 18));
    }

    public function test_withdrawal_fails_insufficient_balance(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '0.001',
            'held_balance' => '0',
        ]);

        $this->expectException(CryptoBalanceException::class);
        $this->expectExceptionMessage('Insufficient balance');

        $this->service->withdraw(new WithdrawalDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '1.0',
            toAddress: '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ));
    }

    public function test_withdrawal_fails_below_minimum(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
            'held_balance' => '0',
        ]);

        $this->expectException(CryptoBalanceException::class);
        $this->expectExceptionMessage('below minimum');

        $this->service->withdraw(new WithdrawalDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.00001',
            toAddress: '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ));
    }

    public function test_withdrawal_fails_for_inactive_wallet(): void
    {
        Wallet::factory()->inactive()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
        ]);

        $this->expectException(CryptoBalanceException::class);
        $this->expectExceptionMessage('inactive');

        $this->service->withdraw(new WithdrawalDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.01',
            toAddress: '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ));
    }

    public function test_held_balance_reduces_available(): void
    {
        $wallet = Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
            'held_balance' => '0.5',
        ]);

        $this->assertEquals(0, bccomp($wallet->available_balance, '0.5', 18));

        $this->expectException(CryptoBalanceException::class);

        $this->service->withdraw(new WithdrawalDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.6',
            toAddress: '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ));
    }

    public function test_cancel_withdrawal_refunds_balance(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
            'held_balance' => '0',
        ]);

        $withdrawal = $this->service->withdraw(new WithdrawalDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.1',
            toAddress: '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ));

        $result = $this->service->cancelTransaction($withdrawal->transactionId, 'User requested');

        $this->assertTrue($result->success);
        $this->assertEquals(TransactionStatus::Cancelled, $result->status);

        $wallet = Wallet::where('user_id', $this->user->id)->where('currency', 'BTC')->first();
        $this->assertEquals(0, bccomp($wallet->balance, '1.0', 18));
    }

    public function test_get_balances_returns_all_wallets(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.5',
        ]);

        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::ETH->value,
            'balance' => '10.0',
        ]);

        $balances = $this->service->getBalances($this->user->id);

        $this->assertCount(2, $balances);
    }

    public function test_release_hold_credits_wallet(): void
    {
        $result = $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '5.0',
            txHash: 'tx_high_risk',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 0,
        ));

        $wallet = Wallet::where('user_id', $this->user->id)->where('currency', 'BTC')->first();
        $this->assertTrue(bccomp($wallet->held_balance, '0', 18) > 0);

        $hold = \App\Models\RiskHold::where('transaction_id', $result->transactionId)->first();

        if ($hold) {
            $this->service->releaseHold($hold->id, 'admin');

            $wallet->refresh();
            $this->assertEquals(0, bccomp($wallet->held_balance, '0', 18));
            $this->assertTrue(bccomp($wallet->balance, '0', 18) > 0);
        }
    }

    public function test_audit_log_created_on_deposit(): void
    {
        $this->service->deposit(new DepositDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.001',
            txHash: 'tx_audit_test',
            fromAddress: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
            confirmations: 6,
        ));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->user->id,
            'action' => 'deposit_created',
        ]);
    }

    public function test_audit_log_created_on_withdrawal(): void
    {
        Wallet::factory()->create([
            'user_id' => $this->user->id,
            'currency' => CryptoCurrency::BTC->value,
            'balance' => '1.0',
            'held_balance' => '0',
        ]);

        $this->service->withdraw(new WithdrawalDTO(
            userId: $this->user->id,
            currency: CryptoCurrency::BTC,
            amount: '0.01',
            toAddress: '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy',
        ));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->user->id,
            'action' => 'withdrawal_created',
        ]);
    }
}
