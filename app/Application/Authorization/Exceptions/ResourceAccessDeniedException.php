<?php

namespace App\Application\Authorization\Exceptions;

use RuntimeException;

final class ResourceAccessDeniedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'You are not authorized to access this resource.'
        );
    }
}
