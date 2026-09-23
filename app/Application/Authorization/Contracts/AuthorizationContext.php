<?php

namespace App\Application\Authorization\Contracts;

interface AuthorizationContext
{
    public function resourceId(): int;

    public function resourceType(): string;
}
