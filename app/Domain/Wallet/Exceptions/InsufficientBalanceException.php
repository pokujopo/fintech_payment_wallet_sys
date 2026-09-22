<?php

namespace App\Domain\Wallet\Exceptions;

use RuntimeException;

final class InsufficientBalanceException extends RuntimeException
{
    public function __construct(
        string $message = 'Insufficient wallet balance.'
    ) {
        parent::__construct($message);
    }
}