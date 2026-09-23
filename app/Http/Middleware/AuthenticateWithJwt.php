<?php

namespace App\Http\Middleware;

use App\Application\Authentication\JWT\Contracts\TokenService;
use App\Application\Identity\Contracts\IdentityResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateWithJwt
{
    public function __construct(
        private readonly TokenService $tokenService,
        private readonly IdentityResolver $identityResolver,
    ) {
    }

    public function handle(
        Request $request,
        Closure $next,
    ): Response {
        $header = $request->header('Authorization');

        if (
            ! $header ||
            ! str_starts_with($header, 'Bearer ')
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $token = trim(
            substr($header, 7)
        );

        if ($token === '') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        try {
            $claims = $this->tokenService->verify($token);

            $userId = (int) ($claims['sub'] ?? 0);

            if ($userId <= 0) {
                throw new \RuntimeException(
                    'Invalid token subject.'
                );
            }

            $user = $this->identityResolver->byId(
                $userId,
            );

            if (! $user) {
                throw new \RuntimeException(
                    'User not found.'
                );
            }

            if ($user->status->value !== 'active') {
                throw new \RuntimeException(
                    'User account is not active.'
                );
            }

            $request->setUserResolver(
                fn () => $user
            );

            return $next($request);
        } catch (\Throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }
    }
}