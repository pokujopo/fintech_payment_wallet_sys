<?php

namespace App\Application\Authentication\JWT\Services;

use App\Application\Authentication\JWT\Contracts\RefreshTokenService as RefreshTokenServiceContract;
use App\Models\RefreshToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class RefreshTokenService implements RefreshTokenServiceContract
{
    public function issue(int $userId): array
    {
        $rawToken = Str::random(128);

        $model = RefreshToken::create([
            'user_id' => $userId,
            'token_hash' => hash(
                'sha256',
                $rawToken,
            ),
            'family_id' => (string) Str::uuid(),
            'expires_at' => Carbon::now()->addSeconds(
                (int) config(
                    'jwt.refresh_ttl',
                    2592000,
                )
            ),
        ]);

        return [
            'token' => $rawToken,
            'model' => $model,
        ];
    }

   public function validate(string $token): RefreshToken
{
    $tokenHash = hash(
        'sha256',
        $token,
    );

    $refreshToken = RefreshToken::query()
        ->where('token_hash', $tokenHash)
        ->first();

    if (! $refreshToken) {
        throw new RuntimeException(
            'Invalid refresh token.'
        );
    }

    /*
     * A revoked token that was already replaced
     * indicates refresh-token replay.
     */
    if (
        $refreshToken->revoked_at !== null &&
        $refreshToken->replaced_by !== null
    ) {
        $this->revokeFamily(
            $refreshToken->family_id,
        );

        throw new RuntimeException(
            'Refresh token replay detected.'
        );
    }

    if ($refreshToken->revoked_at !== null) {
        throw new RuntimeException(
            'Refresh token has been revoked.'
        );
    }

    if ($refreshToken->expires_at->isPast()) {
        throw new RuntimeException(
            'Refresh token has expired.'
        );
    }

    return $refreshToken;
}

    public function rotate(RefreshToken $token): array
    {
        return DB::transaction(function () use ($token) {
            $token->refresh();

            if ($token->revoked_at !== null) {
                throw new RuntimeException(
                    'Refresh token has already been used or revoked.'
                );
            }

            if ($token->expires_at->isPast()) {
                throw new RuntimeException(
                    'Refresh token has expired.'
                );
            }

            $rawToken = Str::random(128);

            $newToken = RefreshToken::create([
                'user_id' => $token->user_id,
                'token_hash' => hash(
                    'sha256',
                    $rawToken,
                ),
                'family_id' => $token->family_id,
                'expires_at' => Carbon::now()->addSeconds(
                    (int) config(
                        'jwt.refresh_ttl',
                        2592000,
                    )
                ),
            ]);

            $token->update([
                'revoked_at' => now(),
                'replaced_by' => $newToken->id,
                'last_used_at' => now(),
            ]);

            return [
                'token' => $rawToken,
                'model' => $newToken,
            ];
        });
    }

    public function revoke(RefreshToken $token): void
    {
        if ($token->revoked_at !== null) {
            return;
        }

        $token->update([
            'revoked_at' => now(),
        ]);
    }
    public function revokeFamily(string $familyId): void
{
    RefreshToken::query()
        ->where('family_id', $familyId)
        ->whereNull('revoked_at')
        ->update([
            'revoked_at' => now(),
        ]);
}
}