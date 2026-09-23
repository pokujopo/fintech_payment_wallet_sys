<?php

namespace App\Application\Authentication\JWT\Services;

use App\Application\Authentication\JWT\Contracts\TokenService;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;

final class JwtTokenService implements TokenService
{
    private function accessTtl(): int
            {
                return (int) config('jwt.access_ttl', 600);
            }

    public function issue(
        int $userId,
        array $claims = [],
    ): string {
        $now = time();

        $payload = array_merge([
            'iss' => config('jwt.issuer'),
            'aud' => config('jwt.audience'),
            'sub' => (string) $userId,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $this->accessTtl(),
            'jti' => bin2hex(random_bytes(16)),
        ], $claims);

        return JWT::encode(
            $payload,
            $this->privateKey(),
            $this->algorithm(),
        );
    }

    public function verify(string $token): array
    {
        try {
            return (array) JWT::decode(
                $token,
                new Key(
                    $this->publicKey(),
                    $this->algorithm(),
                ),
            );
        } catch (\Throwable $e) {
            throw new RuntimeException(
                'Invalid or expired access token.',
                previous: $e,
            );
        }
    }

    private function privateKey(): string
    {
        $key = config('jwt.private_key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException(
                'JWT private key is not configured.'
            );
        }

        return $key;
    }

    private function publicKey(): string
    {
        $key = config('jwt.public_key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException(
                'JWT public key is not configured.'
            );
        }

        return $key;
    }

    private function algorithm(): string
    {
        return (string) config(
            'jwt.algorithm',
            'RS256',
        );
    }
}