<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\AzamPayWebhookController;
use App\Http\Controllers\Api\MockPayWebhookController;
use App\Http\Controllers\Api\DepositController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\WalletController;
/*
|--------------------------------------------------------------------------
| Public Authentication
|--------------------------------------------------------------------------
*/

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->name('auth.register');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('auth.login');
});

/*
|--------------------------------------------------------------------------
| Public Webhooks
|--------------------------------------------------------------------------
*/
Route::post('/webhooks/mockpay', [MockPayWebhookController::class, 'handle']);
Route::post(
    '/v1/mockpay/callback',
    [MockPayWebhookController::class, 'handle']
)->name('payments.webhooks.mockpay');

/*
|--------------------------------------------------------------------------
| Protected API
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    Route::get('/auth/me', [AuthController::class, 'me'])
        ->name('auth.me');

    Route::post('/auth/logout', [AuthController::class, 'logout'])
        ->name('auth.logout');

    Route::post(
        '/wallet/deposit',
        [DepositController::class, 'store']
    )->name('wallet.deposit');

    Route::post( '/wallet/withdraw', [WalletController::class, 'withdraw'] );
    Route::post(
    '/wallet/transfer',
    [WalletController::class, 'transfer']
);
});