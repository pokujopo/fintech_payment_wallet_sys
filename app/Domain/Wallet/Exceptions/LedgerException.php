<?php

namespace App\Domain\Wallet\Exceptions;

use RuntimeException;
use Throwable;

final class LedgerException extends RuntimeException
{
    public function __construct(
        string $message = 'Ledger operation failed.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}