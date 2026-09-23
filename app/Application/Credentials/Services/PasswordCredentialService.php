<?php

namespace App\Application\Credentials\Services;

use App\Application\Credentials\Contracts\CredentialService;
use Illuminate\Support\Facades\Hash;

final class PasswordCredentialService implements CredentialService
{
    public function hash(string $credential): string
    {
        return Hash::make($credential);
    }

    public function verify(
        string $credential,
        string $hashedCredential,
    ): bool {
        return Hash::check(
            $credential,
            $hashedCredential,
        );
    }
}