<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\DepositController;
use App\Http\Controllers\Api\MockPayWebhookController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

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

Route::post(
    '/webhooks/mockpay',
    [MockPayWebhookController::class, 'handle']
);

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

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    Route::get('/auth/me', [AuthController::class, 'me'])
        ->name('auth.me');

    Route::post('/auth/logout', [AuthController::class, 'logout'])
        ->name('auth.logout');

    /*
    |--------------------------------------------------------------------------
    | Wallet - Deposit
    |--------------------------------------------------------------------------
    */

    Route::post(
        '/wallet/deposit',
        [DepositController::class, 'store']
    )
        ->middleware('capability:wallet.deposit')
        ->name('wallet.deposit');

    /*
    |--------------------------------------------------------------------------
    | Wallet - Withdrawal
    |--------------------------------------------------------------------------
    */

    Route::post(
        '/wallet/withdraw',
        [WalletController::class, 'withdraw']
    )
        ->middleware('capability:wallet.withdraw')
        ->name('wallet.withdraw');

    /*
    |--------------------------------------------------------------------------
    | Wallet - Transfer
    |--------------------------------------------------------------------------
    */

    Route::post(
        '/wallet/transfer',
        [WalletController::class, 'transfer']
    )
        ->middleware('capability:wallet.transfer')
        ->name('wallet.transfer');
});