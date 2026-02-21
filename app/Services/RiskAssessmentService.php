<?php

namespace App\Services;

use App\DTOs\DepositDTO;
use App\DTOs\WithdrawalDTO;
use App\Enums\RiskLevel;
use App\Models\Transaction;
use App\Models\Wallet;

class RiskAssessmentService
{
    /**
     * Assess risk level for an incoming deposit.
     *
     * Factors: amount, transaction frequency, blockchain confirmations.
     */
    public function assessDeposit(DepositDTO $dto, Wallet $wallet): RiskLevel
    {
        $score = 0;

        $score += $this->scoreByAmount($dto->amount, $dto->currency->value);
        $score += $this->scoreByFrequency($wallet);
        $score += $this->scoreByConfirmations($dto->confirmations, $dto->currency->value);

        return $this->scoreToLevel($score);
    }

    /**
     * Assess risk level for an outgoing withdrawal.
     *
     * Factors: amount, new address, withdrawal frequency, daily volume.
     */
    public function assessWithdrawal(WithdrawalDTO $dto, Wallet $wallet): RiskLevel
    {
        $score = 0;

        $score += $this->scoreByAmount($dto->amount, $dto->currency->value);
        $score += $this->scoreByFrequency($wallet);
        $score += $this->scoreByNewAddress($dto->toAddress, $wallet);
        $score += $this->scoreByDailyVolume($dto->amount, $wallet);

        return $this->scoreToLevel($score);
    }

    private function scoreByAmount(string $amount, string $currency): int
    {
        $thresholds = [
            'BTC' => ['medium' => '0.1', 'high' => '1.0', 'critical' => '10.0'],
            'ETH' => ['medium' => '1.0', 'high' => '10.0', 'critical' => '100.0'],
            'USDT' => ['medium' => '1000', 'high' => '10000', 'critical' => '100000'],
            'USDC' => ['medium' => '1000', 'high' => '10000', 'critical' => '100000'],
        ];

        $t = $thresholds[$currency] ?? $thresholds['USDT'];

        if (bccomp($amount, $t['critical'], 18) >= 0) return 40;
        if (bccomp($amount, $t['high'], 18) >= 0) return 20;
        if (bccomp($amount, $t['medium'], 18) >= 0) return 10;

        return 0;
    }

    private function scoreByFrequency(Wallet $wallet): int
    {
        $recentCount = Transaction::where('wallet_id', $wallet->id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($recentCount > 20) return 30;
        if ($recentCount > 10) return 15;
        if ($recentCount > 5) return 5;

        return 0;
    }

    private function scoreByConfirmations(int $confirmations, string $currency): int
    {
        $safe = match ($currency) {
            'BTC' => 6,
            'ETH' => 12,
            default => 20,
        };

        if ($confirmations >= $safe) return 0;
        if ($confirmations >= 3) return 5;
        if ($confirmations >= 1) return 15;

        return 30;
    }

    private function scoreByNewAddress(string $address, Wallet $wallet): int
    {
        $usedBefore = Transaction::where('wallet_id', $wallet->id)
            ->where('to_address', $address)
            ->where('status', 'completed')
            ->exists();

        return $usedBefore ? 0 : 10;
    }

    private function scoreByDailyVolume(string $amount, Wallet $wallet): int
    {
        $dailyTotal = Transaction::where('wallet_id', $wallet->id)
            ->whereIn('type', ['withdrawal', 'payment'])
            ->where('created_at', '>=', now()->subDay())
            ->whereNotIn('status', ['failed', 'cancelled'])
            ->sum('amount');

        $totalWithNew = bcadd((string) $dailyTotal, $amount, 18);

        if (bccomp($totalWithNew, bcmul($wallet->balance, '0.8', 18), 18) >= 0) return 20;
        if (bccomp($totalWithNew, bcmul($wallet->balance, '0.5', 18), 18) >= 0) return 10;

        return 0;
    }

    private function scoreToLevel(int $score): RiskLevel
    {
        if ($score >= 40) return RiskLevel::Critical;
        if ($score >= 20) return RiskLevel::High;
        if ($score >= 10) return RiskLevel::Medium;

        return RiskLevel::Low;
    }
}
