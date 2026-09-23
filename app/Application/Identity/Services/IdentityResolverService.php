<?php

namespace App\Application\Identity\Services;

use App\Application\Identity\Contracts\IdentityResolver;
use App\Models\User;

final class IdentityResolverService implements IdentityResolver
{
    public function byPhone(string $phoneNumber): ?User
    {
        return User::query()
            ->where('phone_number', $phoneNumber)
            ->first();
    }

    public function byId(int $id): ?User
    {
        return User::query()->find($id);
    }
}