<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Core\Payment\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class WebhookController extends Controller
{
    public function __construct(
        private readonly WebhookService $webhookService,
    ) {
    }

    public function handle(
        Request $request,
        string $provider
    ): JsonResponse {
        try {
            $signature =
                $request->header('X-Signature')
                ?? $request->header('X-Webhook-Signature')
                ?? $request->header('Authorization');

            $this->webhookService->handle(
                $provider,
                $request->all(),
                $signature
            );

            return response()->json([
                'success' => true,
                'message' => 'Webhook processed.',
            ]);
        } catch (Throwable $e) {

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Webhook processing failed.',
            ], 400);
        }
    }
}