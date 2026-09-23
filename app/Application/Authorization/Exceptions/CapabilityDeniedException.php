<?php

namespace App\Application\Authorization\Exceptions;

use RuntimeException;

final class CapabilityDeniedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'You are not authorized to perform this action.'
        );
    }
}