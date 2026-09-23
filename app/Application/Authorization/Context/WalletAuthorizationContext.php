<?php

namespace App\Application\Authorization\Context;

use App\Application\Authorization\Contracts\AuthorizationContext;
use App\Models\Wallet;

final readonly class WalletAuthorizationContext implements AuthorizationContext
{
    public function __construct(
        private Wallet $wallet,
    ) {
    }

    public function resourceId(): int
    {
        return $this->wallet->id;
    }

    public function resourceType(): string
    {
        return 'wallet';
    }

    public function wallet(): Wallet
    {
        return $this->wallet;
    }
}