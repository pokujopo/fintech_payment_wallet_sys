<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Wallet\Contracts\WalletContract;
use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\WalletFrozenException;
use App\Enums\WalletStatus;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WalletService implements WalletContract
{
    public function lock(int $walletId): Wallet
    {
        return Wallet::query()
            ->whereKey($walletId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function ensureActive(Wallet $wallet): void
    {
        if ($wallet->status !== WalletStatus::ACTIVE) {
            throw new WalletFrozenException(
                "Wallet [{$wallet->id}] is not active."
            );
        }
    }

    public function ensureSufficientBalance(
        Wallet $wallet,
        string $amount,
    ): void {
        $this->validateAmount($amount);

        if (bccomp($wallet->balance, $amount, 4) < 0) {
            throw new InsufficientBalanceException(
                "Insufficient balance for wallet [{$wallet->id}]."
            );
        }
    }

    public function increaseBalance(
        Wallet $wallet,
        string $amount,
    ): void {
        $this->validateAmount($amount);

        $wallet->balance = bcadd(
            $wallet->balance,
            $amount,
            4
        );

        $wallet->save();
    }

    public function decreaseBalance(
        Wallet $wallet,
        string $amount,
    ): void {
        $this->validateAmount($amount);

        $this->ensureSufficientBalance($wallet, $amount);

        $wallet->balance = bcsub(
            $wallet->balance,
            $amount,
            4
        );

        $wallet->save();
    }

    private function validateAmount(string $amount): void
    {
        if (! preg_match('/^\d+(\.\d{1,4})?$/', $amount)) {
            throw new InvalidArgumentException(
                'Amount must be a positive decimal with up to 4 decimal places.'
            );
        }

        if (bccomp($amount, '0', 4) <= 0) {
            throw new InvalidArgumentException(
                'Amount must be greater than zero.'
            );
        }
    }
}