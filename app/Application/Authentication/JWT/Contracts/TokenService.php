<?php

namespace App\Application\Authentication\JWT\Contracts;

interface TokenService
{
    /**
     * @param array<string, mixed> $claims
     */
    public function issue(
        int $userId,
        array $claims = [],
    ): string;

    /**
     * @return array<string, mixed>
     */
    public function verify(string $token): array;
}