<?php

namespace App\Core\Shared\Idempotency\Contracts;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

interface IdempotencyContract
{
    public function begin(
        User $user,
        string $key,
        string $endpoint,
        Request $request,
    ): ?JsonResponse;

    public function complete(
        User $user,
        string $key,
        int $statusCode,
        array $responseBody,
        ?int $transactionId = null,
    ): void;

    public function release(
        User $user,
        string $key,
    ): void;
}