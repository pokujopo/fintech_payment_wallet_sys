<?php

namespace App\Application\Authentication\Contracts;

use App\Models\User;

interface AuthenticationService
{
    /**
     * @return array{
     *     access_token: string,
     *     refresh_token: string,
     *     user: User
     * }
     */
    public function login(
        string $phoneNumber,
        string $password,
    ): array;

   // public function logout(User $user): void;
    public function logout(
    User $user,
    string $refreshToken,
): void;
}