<?php

namespace App\Core\Shared\Idempotency\Services;

use App\Core\Shared\Idempotency\Contracts\IdempotencyContract;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Core\Shared\Idempotency\Exceptions\IdempotencyConflictException;
use RuntimeException;

final class IdempotencyService implements IdempotencyContract
{
    private const TTL_HOURS = 24;

    public function begin(
        User $user,
        string $key,
        string $endpoint,
        Request $request,
    ): ?JsonResponse {
        $key = trim($key);

        if ($key === '') {
            throw new RuntimeException(
                'Idempotency-Key is required.'
            );
        }

        if (strlen($key) > 128) {
            throw new RuntimeException(
                'Idempotency-Key is too long.'
            );
        }

        $requestHash = $this->requestHash($request);

        /*
         * Check existing key.
         *
         * This transaction is intentionally short.
         * We NEVER hold it while calling the payment provider.
         */
        $existing = DB::transaction(function () use (
            $user,
            $key,
        ) {
            return IdempotencyKey::query()
                ->where('user_id', $user->id)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();
        });

        if ($existing) {
            /*
             * Expired keys can be reused.
             */
            if (
                $existing->expires_at
                && $existing->expires_at->isPast()
            ) {
                $existing->update([
                    'endpoint' => $endpoint,
                    'request_hash' => $requestHash,
                    'transaction_id' => null,
                    'response_code' => null,
                    'response_body' => null,
                    'expires_at' => now()->addHours(
                        self::TTL_HOURS
                    ),
                ]);

                return null;
            }

            /*
             * Same key cannot be used for another operation.
             */
            if (
                $existing->endpoint !== $endpoint
                || ! hash_equals(
                    $existing->request_hash,
                    $requestHash
                )
            ) {
                throw new IdempotencyConflictException(
                        'This Idempotency-Key was already used with a different request.'
                    );
            }

            /*
             * Request already completed.
             * Replay the original response.
             */
            if ($existing->response_code !== null) {
                return new JsonResponse(
                    $existing->response_body ?? [],
                    $existing->response_code,
                );
            }

            /*
             * Key exists but no response has been saved yet.
             * Another request is processing it.
             */
            throw new IdempotencyConflictException(
                    'This request is already being processed.'
                );      
        }

        /*
         * Create the idempotency record.
         *
         * The unique index:
         *
         * UNIQUE(user_id, key)
         *
         * protects against concurrent requests.
         */
        try {
            IdempotencyKey::create([
                'user_id' => $user->id,
                'key' => $key,
                'endpoint' => $endpoint,
                'request_hash' => $requestHash,
                'transaction_id' => null,
                'response_code' => null,
                'response_body' => null,
                'expires_at' => now()->addHours(
                    self::TTL_HOURS
                ),
            ]);
        } catch (QueryException $e) {
            /*
             * Another concurrent request won the unique key race.
             *
             * Do not create another transaction.
             */
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            $existing = IdempotencyKey::query()
                ->where('user_id', $user->id)
                ->where('key', $key)
                ->first();

            if (! $existing) {
                throw $e;
            }

            if (
                $existing->endpoint !== $endpoint
                || ! hash_equals(
                    $existing->request_hash,
                    $requestHash
                )
            ) {
                throw new RuntimeException(
                    'This Idempotency-Key was already used with a different request.'
                );
            }

            if ($existing->response_code !== null) {
                return new JsonResponse(
                    $existing->response_body ?? [],
                    $existing->response_code,
                );
            }

            throw new RuntimeException(
                'This request is already being processed.'
            );
        }

        return null;
    }

    public function complete(
        User $user,
        string $key,
        int $statusCode,
        array $responseBody,
        ?int $transactionId = null,
    ): void {
        IdempotencyKey::query()
            ->where('user_id', $user->id)
            ->where('key', $key)
            ->update([
                'response_code' => $statusCode,
                'response_body' => $responseBody,
                'transaction_id' => $transactionId,
            ]);
    }

    private function requestHash(Request $request): string
    {
        $payload = [
            'method' => strtoupper($request->method()),
            'path' => $request->path(),
            'query' => $request->query(),
            'body' => $request->except([
                'password',
                'password_confirmation',
                'token',
                'secret',
            ]),
        ];

        return hash(
            'sha256',
            json_encode(
                $payload,
                JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_PRESERVE_ZERO_FRACTION
            ),
        );
    }

    private function isUniqueViolation(
        QueryException $e,
    ): bool {
        return str_contains(
            strtolower($e->getMessage()),
            'unique constraint'
        );
    }

    public function find(
            User $user,
            string $key,
        ): ?IdempotencyKey {
            return IdempotencyKey::query()
                ->where('user_id', $user->id)
                ->where('key', trim($key))
                ->first();
        }

    public function attachTransaction(
    User $user,
    string $key,
    int $transactionId,
): void {
    IdempotencyKey::query()
        ->where('user_id', $user->id)
        ->where('key', $key)
        ->update([
            'transaction_id' => $transactionId,
        ]);
}

public function release(
    User $user,
    string $key,
): void {
    IdempotencyKey::query()
        ->where('user_id', $user->id)
        ->where('key', trim($key))
        ->whereNull('transaction_id')
        ->whereNull('response_code')
        ->delete();
}

}