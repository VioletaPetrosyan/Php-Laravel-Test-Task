<?php

namespace App\Http\Controllers\Api;

use App\DTOs\DepositDTO;
use App\DTOs\WithdrawalDTO;
use App\Enums\CryptoCurrency;
use App\Exceptions\CryptoBalanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmDepositRequest;
use App\Http\Requests\DepositRequest;
use App\Http\Requests\WithdrawalRequest;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function __construct(
        private readonly CryptoBalanceService $balanceService,
    ) {}

    public function deposit(DepositRequest $request): JsonResponse
    {
        try {
            $dto = new DepositDTO(
                userId: $request->validated('user_id'),
                currency: CryptoCurrency::from($request->validated('currency')),
                amount: $request->validated('amount'),
                txHash: $request->validated('tx_hash'),
                fromAddress: $request->validated('from_address'),
                confirmations: $request->validated('confirmations', 0),
            );

            $result = $this->balanceService->deposit($dto);

            return response()->json($result->toArray(), 201);
        } catch (CryptoBalanceException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function confirmDeposit(ConfirmDepositRequest $request, int $transactionId): JsonResponse
    {
        try {
            $result = $this->balanceService->confirmDeposit(
                $transactionId,
                $request->validated('confirmations'),
            );

            return response()->json($result->toArray());
        } catch (CryptoBalanceException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function withdraw(WithdrawalRequest $request): JsonResponse
    {
        try {
            $dto = new WithdrawalDTO(
                userId: $request->validated('user_id'),
                currency: CryptoCurrency::from($request->validated('currency')),
                amount: $request->validated('amount'),
                toAddress: $request->validated('to_address'),
                memo: $request->validated('memo'),
            );

            $result = $this->balanceService->withdraw($dto);

            return response()->json($result->toArray(), 201);
        } catch (CryptoBalanceException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function cancel(Request $request, int $transactionId): JsonResponse
    {
        try {
            $reason = $request->input('reason', 'Cancelled by user');
            $result = $this->balanceService->cancelTransaction($transactionId, $reason);

            return response()->json($result->toArray());
        } catch (CryptoBalanceException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function history(Request $request, int $userId): JsonResponse
    {
        $transactions = $this->balanceService->getTransactionHistory(
            $userId,
            $request->query('currency'),
            (int) $request->query('per_page', 20),
        );

        return response()->json([
            'success' => true,
            'data' => $transactions,
        ]);
    }
}
