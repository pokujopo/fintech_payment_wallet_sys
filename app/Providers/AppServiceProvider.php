<?php

namespace App\Providers;

use App\Domain\Wallet\Contracts\IdempotencyContract;
use App\Domain\Wallet\Contracts\LedgerContract;
use App\Domain\Wallet\Contracts\TransactionContract;
use App\Domain\Wallet\Contracts\WalletContract;
use App\Domain\Wallet\Services\LedgerService;
use App\Domain\Wallet\Services\TransactionService;
use App\Domain\Wallet\Services\WalletService;
use Illuminate\Support\ServiceProvider;
use App\Domain\Wallet\Services\IdempotencyService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            WalletContract::class,
            WalletService::class
        );
        $this->app->bind(
            IdempotencyContract::class,
            IdempotencyService::class
                );

        $this->app->bind(
            LedgerContract::class,
            LedgerService::class
        );

        $this->app->bind(
            TransactionContract::class,
            TransactionService::class
        );
    }

    public function boot(): void
    {
        RateLimiter::for('wallet', function (Request $request) {
    $userId = $request->user()?->id;

    return Limit::perMinute(30)
        ->by(
            $userId
                ? 'user:' . $userId
                : 'ip:' . $request->ip()
        );
});

RateLimiter::for('payments', function (Request $request) {
    return Limit::perMinute(10)
        ->by(
            'user:' . (
                $request->user()?->id
                ?? $request->ip()
            )
        );
});
    }
}