<?php

namespace App\Application\Identity\Contracts;

use App\Models\User;

interface IdentityResolver
{
    public function byPhone(string $phoneNumber): ?User;

    public function byId(int $id): ?User;
}