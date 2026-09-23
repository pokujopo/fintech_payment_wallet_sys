<?php

namespace App\Core\Shared\Idempotency\Services;

use Illuminate\Http\Request;

class RequestHashService
{
    public function make(Request $request): string
    {
        $payload = [
            'method' => $request->method(),
            'path' => $request->path(),
            'query' => $request->query(),
            'body' => $request->except([
                'password',
                'password_confirmation',
            ]),
        ];

        return hash(
            'sha256',
            json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            )
        );
    }
}