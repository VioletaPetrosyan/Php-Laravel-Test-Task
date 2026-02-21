<?php

namespace App\Http\Controllers\Api;

use App\Enums\CryptoCurrency;
use App\Http\Controllers\Controller;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;

class WalletController extends Controller
{
    public function __construct(
        private readonly CryptoBalanceService $balanceService,
    ) {}

    public function balances(int $userId): JsonResponse
    {
        $balances = $this->balanceService->getBalances($userId);

        return response()->json([
            'success' => true,
            'data' => $balances,
        ]);
    }

    public function wallet(int $userId, string $currency): JsonResponse
    {
        $cryptoCurrency = CryptoCurrency::from(strtoupper($currency));
        $wallet = $this->balanceService->getOrCreateWallet($userId, $cryptoCurrency);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $wallet->id,
                'currency' => $wallet->currency->value,
                'balance' => $wallet->balance,
                'held_balance' => $wallet->held_balance,
                'available_balance' => $wallet->available_balance,
                'is_active' => $wallet->is_active,
            ],
        ]);
    }
}
