<?php

namespace App\Application\Authentication\Services;

use App\Application\Authentication\Contracts\AuthenticationService as AuthenticationServiceContract;
use App\Application\Authentication\Exceptions\AuthenticationException;
use App\Application\Authentication\Exceptions\InvalidCredentialsException;
use App\Application\Authentication\JWT\Contracts\RefreshTokenService;
use App\Application\Authentication\JWT\Contracts\TokenService;
use App\Application\Credentials\Contracts\CredentialService;
use App\Application\Identity\Contracts\IdentityResolver;
use App\Models\User;

final class AuthenticationService implements AuthenticationServiceContract
{
    public function __construct(
        private readonly IdentityResolver $identityResolver,
        private readonly CredentialService $credentialService,
        private readonly TokenService $tokenService,
        private readonly RefreshTokenService $refreshTokenService,
    ) {
    }

    public function login(
        string $phoneNumber,
        string $password,
    ): array {
        $user = $this->identityResolver->byPhone(
            $phoneNumber,
        );

        if (
            ! $user ||
            ! $this->credentialService->verify(
                $password,
                $user->password,
            )
        ) {
            throw new InvalidCredentialsException();
        }

        if ($user->status->value !== 'active') {
            throw new AuthenticationException(
                'User account is not active.'
            );
        }

        $accessToken = $this->tokenService->issue(
            $user->id,
        );

        $refresh = $this->refreshTokenService->issue(
            $user->id,
        );

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refresh['token'],
            'user' => $user,
        ];
    }

    

    public function logout(
            User $user,
            string $refreshToken,
        ): void {
            $token = $this->refreshTokenService->validate(
                $refreshToken,
            );

            if ((int) $token->user_id !== (int) $user->id) {
                throw new AuthenticationException(
                    'Invalid refresh token.'
                );
            }

            $this->refreshTokenService->revokeFamily(
                $token->family_id,
            );
        }
}