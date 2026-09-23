<?php

namespace App\Application\Credentials\Contracts;

interface CredentialService
{
    public function hash(string $credential): string;

    public function verify(
        string $credential,
        string $hashedCredential,
    ): bool;
}