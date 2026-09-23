<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Core\Payment\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;

final class MockPayWebhookController extends Controller
{
    public function __construct(
        private readonly WebhookService $webhookService,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();

        // TEMPORARY DEBUG - remove once the integration is confirmed working.
        Log::info('MOCKPAY CALLBACK DEBUG', [
            'headers' => $request->headers->all(),
            'payload' => $payload,
        ]);

        $signature = $payload['signature']
            ?? $request->header('X-MockPay-Signature')
            ?? $request->header('Signature');

        try {
            $event = $this->webhookService->handle(
                provider: 'mockpay',
                payload: $payload,
                signature: is_string($signature)
                    ? trim($signature)
                    : null,
            );

            return response()->json([
                'success' => true,
                'message' => 'Callback processed successfully.',
                'event_id' => $event->event_id,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ], Response::HTTP_BAD_REQUEST);
        }
    }
}