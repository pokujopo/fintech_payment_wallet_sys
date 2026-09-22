<?php

namespace App\Domain\Wallet\Exceptions;

use RuntimeException;

final class InvalidTransactionException extends RuntimeException
{
    public function __construct(
        string $message = 'Invalid transaction.'
    ) {
        parent::__construct($message);
    }
}