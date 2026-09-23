<?php

namespace App\Core\Payment\Exceptions;

use RuntimeException;

final class UnsupportedPaymentProviderException extends RuntimeException
{
    public function __construct(string $provider)
    {
        parent::__construct(
            "Payment provider [{$provider}] is not supported."
        );
    }
}