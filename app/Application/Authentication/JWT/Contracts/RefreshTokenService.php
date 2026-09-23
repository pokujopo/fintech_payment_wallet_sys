<?php

namespace App\Application\Authentication\JWT\Contracts;

use App\Models\RefreshToken;

interface RefreshTokenService
{
    /**
     * @return array{
     *     token: string,
     *     model: RefreshToken
     * }
     */
    public function issue(int $userId): array;

    public function validate(string $token): RefreshToken;

    /**
     * @return array{
     *     token: string,
     *     model: RefreshToken
     * }
     */
    public function rotate(RefreshToken $token): array;

    public function revoke(RefreshToken $token): void;
    public function revokeFamily(string $familyId): void;
    
}