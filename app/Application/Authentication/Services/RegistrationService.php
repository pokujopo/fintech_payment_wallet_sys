<?php

namespace App\Application\Authentication\Services;

use App\Application\Authentication\Contracts\RegistrationService as RegistrationServiceContract;
use App\Application\Authentication\JWT\Contracts\RefreshTokenService;
use App\Application\Authentication\JWT\Contracts\TokenService;
use App\Application\Credentials\Contracts\CredentialService;
use App\Core\Ledger\Services\AccountService;
use App\Enums\Currency;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

final class RegistrationService implements RegistrationServiceContract
{
    public function __construct(
        private readonly CredentialService $credentialService,
        private readonly AccountService $accountService,
        private readonly TokenService $tokenService,
        private readonly RefreshTokenService $refreshTokenService,
    ) {
    }

    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone_number' => $data['phone_number'],
                'password' => $this->credentialService->hash(
                    $data['password'],
                ),
                'role' => 'customer',
                'status' => 'active',
            ]);

            $wallet = Wallet::create([
                'user_id' => $user->id,
                'currency' => Currency::TZS,
                'balance' => '0.0000',
                'status' => 'active',
            ]);

            $account = $this->accountService->walletAccount(
                $wallet,
            );

            $accessToken = $this->tokenService->issue(
                $user->id,
            );

            $refresh = $this->refreshTokenService->issue(
                $user->id,
            );

            return [
                'user' => $user,
                'wallet' => $wallet,
                'account' => $account,
                'access_token' => $accessToken,
                'refresh_token' => $refresh['token'],
            ];
        });
    }
}