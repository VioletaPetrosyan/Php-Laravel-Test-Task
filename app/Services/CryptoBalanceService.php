<?php

namespace App\Services;

use App\DTOs\DepositDTO;
use App\DTOs\TransactionResultDTO;
use App\DTOs\WithdrawalDTO;
use App\Enums\CryptoCurrency;
use App\Enums\RiskLevel;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\CryptoBalanceException;
use App\Models\AuditLog;
use App\Models\RiskHold;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CryptoBalanceService
{
    public function __construct(
        private readonly RiskAssessmentService $riskService,
    ) {}

    /**
     * Get or create a wallet for the given user and currency.
     */
    public function getOrCreateWallet(int $userId, CryptoCurrency $currency): Wallet
    {
        return Wallet::firstOrCreate(
            ['user_id' => $userId, 'currency' => $currency->value],
            ['balance' => '0', 'held_balance' => '0', 'is_active' => true],
        );
    }

    /**
     * Credit funds (deposit) with risk assessment.
     *
     * Flow: check tx_hash duplicate -> assess risk -> create transaction
     * -> update balance -> create hold if high risk.
     */
    public function deposit(DepositDTO $dto): TransactionResultDTO
    {
        if ($dto->txHash && Transaction::where('tx_hash', $dto->txHash)->exists()) {
            throw CryptoBalanceException::duplicateTransaction($dto->txHash);
        }

        return DB::transaction(function () use ($dto) {
            $wallet = $this->getOrCreateWallet($dto->userId, $dto->currency);
            $this->ensureWalletActive($wallet);

            $wallet->lockForUpdate();
            $wallet->refresh();

            $riskLevel = $this->riskService->assessDeposit($dto, $wallet);
            $requiredConfirmations = $riskLevel->requiredConfirmations();
            $isConfirmed = $dto->confirmations >= $requiredConfirmations;

            $status = $isConfirmed
                ? TransactionStatus::Completed
                : TransactionStatus::Confirming;

            $balanceBefore = $wallet->balance;

            if ($isConfirmed && $riskLevel === RiskLevel::Low) {
                $wallet->balance = bcadd($wallet->balance, $dto->amount, 18);
            } else {
                $wallet->held_balance = bcadd($wallet->held_balance, $dto->amount, 18);
            }

            $wallet->save();

            $balanceAfter = $wallet->balance;

            $transaction = Transaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $dto->userId,
                'uuid' => Str::uuid()->toString(),
                'type' => TransactionType::Deposit,
                'status' => $status,
                'currency' => $dto->currency,
                'amount' => $dto->amount,
                'fee' => '0',
                'net_amount' => $dto->amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'tx_hash' => $dto->txHash,
                'from_address' => $dto->fromAddress,
                'to_address' => $wallet->address,
                'confirmations' => $dto->confirmations,
                'required_confirmations' => $requiredConfirmations,
                'risk_level' => $riskLevel,
                'confirmed_at' => $isConfirmed ? now() : null,
                'completed_at' => $status === TransactionStatus::Completed ? now() : null,
            ]);

            if ($riskLevel !== RiskLevel::Low) {
                $this->createRiskHold($transaction, $wallet, $riskLevel);
            }

            $this->audit($dto->userId, $transaction, 'deposit_created', [
                'amount' => $dto->amount,
                'risk_level' => $riskLevel->value,
                'confirmations' => $dto->confirmations,
            ]);

            return new TransactionResultDTO(
                success: true,
                transactionId: $transaction->id,
                status: $status,
                message: $this->depositMessage($status, $riskLevel),
                availableBalance: $wallet->available_balance,
            );
        });
    }

    /**
     * Confirm a deposit — called when blockchain confirmation count is updated.
     */
    public function confirmDeposit(int $transactionId, int $confirmations): TransactionResultDTO
    {
        return DB::transaction(function () use ($transactionId, $confirmations) {
            $transaction = Transaction::lockForUpdate()->findOrFail($transactionId);

            if ($transaction->status->isFinal()) {
                throw CryptoBalanceException::transactionAlreadyFinal(
                    $transactionId, $transaction->status->value
                );
            }

            $transaction->confirmations = $confirmations;
            $wasConfirmed = $transaction->isConfirmed();

            if ($wasConfirmed && $transaction->status === TransactionStatus::Confirming) {
                $transaction->status = TransactionStatus::Completed;
                $transaction->confirmed_at = now();
                $transaction->completed_at = now();
            }

            $transaction->save();

            if ($wasConfirmed) {
                $this->releaseDepositHolds($transaction);
            }

            return new TransactionResultDTO(
                success: true,
                transactionId: $transaction->id,
                status: $transaction->status,
                message: $wasConfirmed
                    ? 'Deposit confirmed and credited'
                    : "Waiting for confirmations: {$confirmations}/{$transaction->required_confirmations}",
            );
        });
    }

    /**
     * Debit funds (withdrawal) with risk assessment and balance verification.
     *
     * Flow: validate amount -> check balance -> assess risk
     * -> create transaction -> update balance.
     */
    public function withdraw(WithdrawalDTO $dto): TransactionResultDTO
    {
        $minWithdrawal = $dto->currency->minWithdrawal();
        if (bccomp($dto->amount, $minWithdrawal, 18) < 0) {
            throw CryptoBalanceException::withdrawalBelowMinimum($dto->amount, $minWithdrawal);
        }

        return DB::transaction(function () use ($dto) {
            $wallet = Wallet::where('user_id', $dto->userId)
                ->where('currency', $dto->currency->value)
                ->lockForUpdate()
                ->first();

            if (!$wallet) {
                throw CryptoBalanceException::walletNotFound($dto->userId, $dto->currency->value);
            }

            $this->ensureWalletActive($wallet);

            $fee = $dto->currency->networkFee();
            $totalRequired = bcadd($dto->amount, $fee, 18);

            if (!$wallet->hasAvailableBalance($totalRequired)) {
                throw CryptoBalanceException::insufficientBalance(
                    $wallet->available_balance, $totalRequired
                );
            }

            $riskLevel = $this->riskService->assessWithdrawal($dto, $wallet);

            $balanceBefore = $wallet->balance;
            $wallet->balance = bcsub($wallet->balance, $totalRequired, 18);
            $wallet->save();

            $status = $riskLevel === RiskLevel::Critical
                ? TransactionStatus::Pending
                : TransactionStatus::Confirming;

            $transaction = Transaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $dto->userId,
                'uuid' => Str::uuid()->toString(),
                'type' => TransactionType::Withdrawal,
                'status' => $status,
                'currency' => $dto->currency,
                'amount' => $dto->amount,
                'fee' => $fee,
                'net_amount' => $dto->amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $wallet->balance,
                'to_address' => $dto->toAddress,
                'risk_level' => $riskLevel,
                'metadata' => $dto->memo ? ['memo' => $dto->memo] : null,
            ]);

            if ($riskLevel === RiskLevel::Critical) {
                $this->createRiskHold($transaction, $wallet, $riskLevel);
            }

            if ($fee !== '0' && bccomp($fee, '0', 18) > 0) {
                $this->recordFee($wallet, $transaction, $fee);
            }

            $this->audit($dto->userId, $transaction, 'withdrawal_created', [
                'amount' => $dto->amount,
                'fee' => $fee,
                'to_address' => $dto->toAddress,
                'risk_level' => $riskLevel->value,
            ]);

            return new TransactionResultDTO(
                success: true,
                transactionId: $transaction->id,
                status: $status,
                message: $this->withdrawalMessage($status, $riskLevel),
                availableBalance: $wallet->available_balance,
            );
        });
    }

    /**
     * Get user balances across all wallets.
     */
    public function getBalances(int $userId): array
    {
        $wallets = Wallet::where('user_id', $userId)
            ->where('is_active', true)
            ->get();

        return $wallets->map(fn (Wallet $w) => [
            'currency' => $w->currency->value,
            'balance' => $w->balance,
            'held_balance' => $w->held_balance,
            'available_balance' => $w->available_balance,
        ])->toArray();
    }

    /**
     * Get paginated transaction history for a user.
     */
    public function getTransactionHistory(int $userId, ?string $currency = null, int $perPage = 20): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = Transaction::where('user_id', $userId)
            ->orderByDesc('created_at');

        if ($currency) {
            $query->where('currency', $currency);
        }

        return $query->paginate($perPage);
    }

    /**
     * Manually release a risk hold (by administrator).
     */
    public function releaseHold(int $holdId, string $releasedBy): void
    {
        DB::transaction(function () use ($holdId, $releasedBy) {
            $hold = RiskHold::lockForUpdate()->findOrFail($holdId);

            if ($hold->is_released) {
                return;
            }

            $wallet = Wallet::lockForUpdate()->findOrFail($hold->wallet_id);

            $hold->update([
                'is_released' => true,
                'released_at' => now(),
                'released_by' => $releasedBy,
            ]);

            $transaction = $hold->transaction;

            if ($transaction->type === TransactionType::Deposit) {
                $wallet->held_balance = bcsub($wallet->held_balance, $hold->amount, 18);
                $wallet->balance = bcadd($wallet->balance, $hold->amount, 18);
                $wallet->save();

                if (!$transaction->riskHolds()->where('is_released', false)->exists()) {
                    $transaction->update([
                        'status' => TransactionStatus::Completed,
                        'completed_at' => now(),
                        'balance_after' => $wallet->balance,
                    ]);
                }
            }

            $this->audit($wallet->user_id, $transaction, 'hold_released', [
                'hold_id' => $holdId,
                'released_by' => $releasedBy,
                'amount' => $hold->amount,
            ]);
        });
    }

    /**
     * Automatically release expired risk holds.
     */
    public function releaseExpiredHolds(): int
    {
        $expired = RiskHold::where('is_released', false)
            ->whereNotNull('hold_until')
            ->where('hold_until', '<=', now())
            ->get();

        $released = 0;

        foreach ($expired as $hold) {
            $this->releaseHold($hold->id, 'system:auto_release');
            $released++;
        }

        return $released;
    }

    /**
     * Cancel a transaction (only for pending/confirming states).
     */
    public function cancelTransaction(int $transactionId, string $reason): TransactionResultDTO
    {
        return DB::transaction(function () use ($transactionId, $reason) {
            $transaction = Transaction::lockForUpdate()->findOrFail($transactionId);

            if ($transaction->status->isFinal()) {
                throw CryptoBalanceException::transactionAlreadyFinal(
                    $transactionId, $transaction->status->value
                );
            }

            $wallet = Wallet::lockForUpdate()->findOrFail($transaction->wallet_id);

            if ($transaction->type === TransactionType::Withdrawal) {
                $totalRefund = bcadd($transaction->amount, $transaction->fee, 18);
                $wallet->balance = bcadd($wallet->balance, $totalRefund, 18);
            } elseif ($transaction->type === TransactionType::Deposit) {
                $wallet->held_balance = bcsub($wallet->held_balance, $transaction->amount, 18);
            }

            $wallet->save();

            $transaction->update([
                'status' => TransactionStatus::Cancelled,
                'failure_reason' => $reason,
            ]);

            $transaction->riskHolds()
                ->where('is_released', false)
                ->update(['is_released' => true, 'released_at' => now(), 'released_by' => 'system:cancel']);

            $this->audit($transaction->user_id, $transaction, 'transaction_cancelled', [
                'reason' => $reason,
            ]);

            return new TransactionResultDTO(
                success: true,
                transactionId: $transaction->id,
                status: TransactionStatus::Cancelled,
                message: 'Transaction cancelled',
                availableBalance: $wallet->available_balance,
            );
        });
    }

    private function ensureWalletActive(Wallet $wallet): void
    {
        if (!$wallet->is_active) {
            throw CryptoBalanceException::walletInactive($wallet->id);
        }
    }

    private function createRiskHold(Transaction $transaction, Wallet $wallet, RiskLevel $riskLevel): RiskHold
    {
        $holdMinutes = $riskLevel->holdDurationMinutes();

        return RiskHold::create([
            'transaction_id' => $transaction->id,
            'wallet_id' => $wallet->id,
            'amount' => $transaction->type->isCredit() ? $transaction->amount : '0',
            'reason' => "Auto-hold: risk level {$riskLevel->value}",
            'risk_level' => $riskLevel,
            'hold_until' => $holdMinutes > 0 ? now()->addMinutes($holdMinutes) : null,
        ]);
    }

    private function releaseDepositHolds(Transaction $transaction): void
    {
        $holds = $transaction->riskHolds()->where('is_released', false)->get();

        foreach ($holds as $hold) {
            $wallet = Wallet::lockForUpdate()->findOrFail($hold->wallet_id);

            if ($hold->risk_level === RiskLevel::Low || $hold->risk_level === RiskLevel::Medium) {
                $wallet->held_balance = bcsub($wallet->held_balance, $hold->amount, 18);
                $wallet->balance = bcadd($wallet->balance, $hold->amount, 18);
                $wallet->save();

                $hold->update([
                    'is_released' => true,
                    'released_at' => now(),
                    'released_by' => 'system:confirmed',
                ]);
            }
        }
    }

    private function recordFee(Wallet $wallet, Transaction $parentTransaction, string $fee): void
    {
        Transaction::create([
            'wallet_id' => $wallet->id,
            'user_id' => $wallet->user_id,
            'uuid' => Str::uuid()->toString(),
            'type' => TransactionType::Fee,
            'status' => TransactionStatus::Completed,
            'currency' => $wallet->currency,
            'amount' => $fee,
            'fee' => '0',
            'net_amount' => $fee,
            'balance_before' => $parentTransaction->balance_before,
            'balance_after' => $parentTransaction->balance_after,
            'metadata' => ['parent_transaction_id' => $parentTransaction->id],
            'completed_at' => now(),
        ]);
    }

    private function audit(int $userId, Transaction $transaction, string $action, array $details = []): void
    {
        AuditLog::create([
            'user_id' => $userId,
            'transaction_id' => $transaction->id,
            'action' => $action,
            'details' => $details,
            'ip_address' => request()?->ip(),
        ]);
    }

    private function depositMessage(TransactionStatus $status, RiskLevel $riskLevel): string
    {
        if ($status === TransactionStatus::Completed && $riskLevel === RiskLevel::Low) {
            return 'Deposit completed successfully';
        }

        return match ($riskLevel) {
            RiskLevel::Low => 'Deposit is waiting for blockchain confirmations',
            RiskLevel::Medium => 'Deposit is being processed with standard verification',
            RiskLevel::High => 'Deposit is under enhanced review due to risk assessment',
            RiskLevel::Critical => 'Deposit is held for manual review due to high risk',
        };
    }

    private function withdrawalMessage(TransactionStatus $status, RiskLevel $riskLevel): string
    {
        return match ($status) {
            TransactionStatus::Pending => 'Withdrawal requires manual approval due to risk level',
            TransactionStatus::Confirming => 'Withdrawal is being processed',
            default => 'Withdrawal submitted',
        };
    }
}
