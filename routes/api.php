<?php

use App\Http\Controllers\Api\RiskHoldController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::prefix('wallets')->group(function () {
        Route::get('/{userId}/balances', [WalletController::class, 'balances']);
        Route::get('/{userId}/{currency}', [WalletController::class, 'wallet']);
    });

    Route::prefix('transactions')->group(function () {
        Route::post('/deposit', [TransactionController::class, 'deposit']);
        Route::post('/deposit/{transactionId}/confirm', [TransactionController::class, 'confirmDeposit']);
        Route::post('/withdraw', [TransactionController::class, 'withdraw']);
        Route::post('/{transactionId}/cancel', [TransactionController::class, 'cancel']);
        Route::get('/{userId}/history', [TransactionController::class, 'history']);
    });

    Route::prefix('risk-holds')->group(function () {
        Route::get('/', [RiskHoldController::class, 'index']);
        Route::post('/{holdId}/release', [RiskHoldController::class, 'release']);
        Route::post('/release-expired', [RiskHoldController::class, 'releaseExpired']);
    });
});
