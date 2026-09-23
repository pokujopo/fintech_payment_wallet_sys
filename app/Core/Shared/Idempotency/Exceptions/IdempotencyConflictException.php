<?php

namespace App\Core\Shared\Idempotency\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class IdempotencyConflictException extends RuntimeException
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'error' => 'idempotency_conflict',
        ], 409);
    }
}