<?php

namespace App\Domain\Wallet\Contracts;

use App\Models\Wallet;

interface WalletContract
{
    public function lock(int $walletId): Wallet;

    public function ensureActive(Wallet $wallet): void;

    public function ensureSufficientBalance(
        Wallet $wallet,
        string $amount,
    ): void;

    public function increaseBalance(
        Wallet $wallet,
        string $amount,
    ): void;

    public function decreaseBalance(
        Wallet $wallet,
        string $amount,
    ): void;
}