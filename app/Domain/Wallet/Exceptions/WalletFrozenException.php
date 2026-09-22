<?php

namespace App\Domain\Wallet\Exceptions;

use RuntimeException;

final class WalletFrozenException extends RuntimeException
{
    public function __construct(
        string $message = 'Wallet is not available for this operation.'
    ) {
        parent::__construct($message);
    }
}