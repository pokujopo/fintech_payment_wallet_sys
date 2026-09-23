<?php

namespace App\Application\Authentication\Contracts;

use App\Models\User;

interface RegistrationService
{
    /**
     * @return array{
     *     user: User,
     *     wallet: \App\Models\Wallet,
     *     account: \App\Models\Account,
     *     access_token: string,
     *     refresh_token: string
     * }
     */
    public function register(array $data): array;
}