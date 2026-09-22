<?php

namespace App\Domain\Wallet\Exceptions;

use RuntimeException;
use Throwable;

final class PaymentGatewayException extends RuntimeException
{
    public function __construct(
        string $message = 'Payment gateway request failed.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}