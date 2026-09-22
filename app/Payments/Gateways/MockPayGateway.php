<?php

namespace App\Payments\Gateways;

use App\Domain\Wallet\DTOs\DepositData;
use App\Domain\Wallet\DTOs\PaymentGatewayResult;
use App\Domain\Wallet\DTOs\WithdrawalData;
use App\Domain\Wallet\Contracts\PaymentGatewayInterface;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Illuminate\Support\Facades\Log;

class MockPayGateway implements PaymentGatewayInterface
{
    public function collect(
        DepositData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        $response = $this->http()
            ->acceptJson()
            ->asJson()
            ->post('/payments/collect', [
                'accountNumber' => $data->phoneNumber,
                'amount' => (string) $data->amount,
                'currency' => $data->currency,
                'provider' => $this->normalizeProvider($data->operator),
                'externalId' => (string) $transaction->reference,
                'callbackUrl' => $this->callbackUrl(),
            ]);

        return $this->toResult($response, $transaction, 'collect');
    }

    public function payout(
        WithdrawalData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        $response = $this->http()
            ->acceptJson()
            ->asJson()
            ->post('/payouts/disburse', [
                'recipientAccountNumber' => $data->phoneNumber,
                'amount' => (string) $data->amount,
                'currency' => $data->currency,
                'provider' => $this->normalizeProvider($data->operator),
                'externalId' => (string) $transaction->reference,
                'callbackUrl' => $this->callbackUrl(),
            ]);

        return $this->toResult($response, $transaction, 'payout');
    }

    public function checkStatus(
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        $transactionId = $attempt->provider_reference;

        if (! is_string($transactionId) || $transactionId === '') {
            throw new RuntimeException(
                'Cannot check MockPay status: attempt has no provider_reference yet.'
            );
        }

        $response = $this->http()->get("/payments/{$transactionId}");

        if ($response->status() === 404) {
            $response = $this->http()->get("/payouts/{$transactionId}");
        }

        $body = $response->json();

        if (! is_array($body) || ! ($body['success'] ?? false)) {
            return new PaymentGatewayResult(
                success: false,
                status: 'unknown',
                providerReference: $transactionId,
                providerTransactionId: $transactionId,
                message: $body['message'] ?? 'MockPay transaction not found.',
                data: is_array($body)
                    ? $body
                    : ['raw_body' => $response->body()],
            );
        }

        $status = strtolower(
            (string) ($body['status'] ?? 'processing')
        );

        return new PaymentGatewayResult(
            success: $status === 'success',
            status: $status,
            providerReference: $transactionId,
            providerTransactionId: $transactionId,
            message: $body['message'] ?? null,
            data: $body,
        );
    }

    public function verifyWebhook(
        array $payload,
        ?string $signature = null,
    ): PaymentGatewayResult {
        /*
        |--------------------------------------------------------------------------
        | 1. Signature must exist
        |--------------------------------------------------------------------------
        */

        if (
            ! is_string($signature)
            || trim($signature) === ''
        ) {
            return new PaymentGatewayResult(
                success: false,
                status: 'invalid_signature',
                message: 'MockPay webhook signature is missing.',
                data: $payload,
            );
        }

        /*
        |--------------------------------------------------------------------------
        | 2. Read signed fields
        |--------------------------------------------------------------------------
        */

        $utilityReference = (string) (
            $payload['utilityref'] ?? ''
        );

        $externalReference = (string) (
            $payload['externalreference'] ?? ''
        );

        $transactionStatus = (string) (
            $payload['transactionstatus'] ?? ''
        );

        $operator = (string) (
            $payload['operator'] ?? ''
        );

        /*
        |--------------------------------------------------------------------------
        | 3. Validate required webhook fields
        |--------------------------------------------------------------------------
        */

        if (
            $utilityReference === ''
            || $externalReference === ''
            || $transactionStatus === ''
            || $operator === ''
        ) {
            return new PaymentGatewayResult(
                success: false,
                status: 'invalid_payload',
                message: 'Required MockPay webhook fields are missing.',
                data: $payload,
            );
        }

        /*
        |--------------------------------------------------------------------------
        | 4. Verify MockPay signature
        |--------------------------------------------------------------------------
        |
        | MockPay signs:
        |
        | utilityref + externalreference + transactionstatus + operator
        |
        */

        $publicKey = $this->publicKey();

        $message =
            $utilityReference
            . $externalReference
            . $transactionStatus
            . $operator;

        $decodedSignature = base64_decode(
            $signature,
            true
        );

        if ($decodedSignature === false) {
            return new PaymentGatewayResult(
                success: false,
                status: 'invalid_signature',
                message: 'MockPay webhook signature is not valid Base64.',
                data: $payload,
            );
        }

        $verified = openssl_verify(
            $message,
            $decodedSignature,
            $publicKey,
            OPENSSL_ALGO_SHA256
        );

        if ($verified !== 1) {
            return new PaymentGatewayResult(
                success: false,
                status: 'invalid_signature',
                message: 'MockPay webhook signature verification failed.',
                data: $payload,
            );
        }

        /*
        |--------------------------------------------------------------------------
        | 5. Normalize transaction status
        |--------------------------------------------------------------------------
        */

        $status = strtolower(
            trim($transactionStatus)
        );

        $success = in_array(
            $status,
            [
                'success',
                'successful',
                'completed',
                'complete',
                'settled',
            ],
            true
        );

        /*
        |--------------------------------------------------------------------------
        | 6. IMPORTANT: Provider reference mapping
        |--------------------------------------------------------------------------
        |
        | Initial collect request:
        |
        | transaction.reference
        |        ↓
        | MockPay externalId
        |
        | MockPay response:
        |
        | transactionId
        |        ↓
        | PaymentAttempt.provider_reference
        |
        | MockPay webhook:
        |
        | transid
        |        ↓
        | Same provider transactionId
        |
        | Therefore providerReference MUST be transid.
        |
        | utilityref is the original internal/external request reference,
        | NOT the provider transaction ID.
        |
        */

        $providerTransactionId = $this->stringValue(
            $payload['transid'] ?? null
        );

        return new PaymentGatewayResult(
            success: $success,
            status: $status,

            providerReference: $providerTransactionId,

            providerTransactionId: $providerTransactionId,

            message: $success
                ? 'MockPay webhook verified successfully.'
                : 'MockPay webhook verified, but payment was not successful.',

            data: $payload,
        );
    }

    private function toResult(
        $response,
        Transaction $transaction,
        string $operation
    ): PaymentGatewayResult {
        $rawBody = $response->body();
        $body = $response->json();

        if (empty($rawBody) || ! is_array($body)) {
            Log::warning(
                "MockPay {$operation} returned non-JSON/empty response",
                [
                    'status' => $response->status(),
                    'body' => $rawBody,
                    'reference' => $transaction->reference,
                ]
            );

            return new PaymentGatewayResult(
                success: false,
                status: 'processing',
                providerReference: null,
                providerTransactionId: null,
                message:
                    'MockPay returned an empty or invalid response. Pending callback/verification.',
                data: [
                    'http_status' => $response->status(),
                    'raw_body' => $rawBody,
                ]
            );
        }

        if ($response->status() === 422) {
            return new PaymentGatewayResult(
                success: false,
                status: 'failed',
                providerReference: null,
                providerTransactionId: null,
                message:
                    $body['message']
                    ?? 'MockPay rejected the request.',
                data: $body,
            );
        }

        $success = (bool) (
            $body['success']
            ?? $response->successful()
        );

        $reference = $this->stringValue(
            $body['transactionId'] ?? null
        );

        return new PaymentGatewayResult(
            success: $success,
            status: $this->normalizeStatus(
                $body,
                $success
            ),
            providerReference: $reference,
            providerTransactionId: $reference,
            message:
                $body['message']
                ?? $response->reason(),
            data: $body,
        );
    }

    private function publicKey(): string
    {
        return Cache::remember(
            'payments.mockpay.public_key',
            now()->addHours(24),
            function (): string {
                $response = $this->http()
                    ->get('/simulator/public-key');

                if (! $response->successful()) {
                    throw new RuntimeException(
                        'Unable to retrieve MockPay public key.'
                    );
                }

                $body = $response->json();

                $key =
                    $body['publicKey']
                    ?? $body['public_key']
                    ?? null;

                if (
                    ! is_string($key)
                    || trim($key) === ''
                ) {
                    throw new RuntimeException(
                        'MockPay public key was not returned.'
                    );
                }

                return $key;
            }
        );
    }

    private function callbackUrl(): string
    {
        $url = config(
            'services.payments.providers.mockpay.callback_url'
        );

        if (
            ! is_string($url)
            || trim($url) === ''
        ) {
            throw new RuntimeException(
                'MockPay callback_url is not configured (MOCKPAY_CALLBACK_URL in .env).'
            );
        }

        return $url;
    }

    private function http(): PendingRequest
    {
        return Http::asJson()
            ->acceptJson()
            ->connectTimeout(
                (int) config(
                    'services.payments.providers.mockpay.connect_timeout',
                    10
                )
            )
            ->timeout(
                (int) config(
                    'services.payments.providers.mockpay.timeout',
                    30
                )
            )
            ->baseUrl(
                rtrim(
                    config(
                        'services.payments.providers.mockpay.base_url'
                    ),
                    '/'
                )
            );
    }

    private function normalizeProvider(
        string $provider
    ): string {
        return match (strtolower(trim($provider))) {
            'airtel',
            'airtel-money' => 'Airtel',

            'tigo',
            'tigo-pesa' => 'Tigo',

            'halotel',
            'halopesa',
            'halo-pesa' => 'Halopesa',

            'azampesa',
            'azam-pesa' => 'Azampesa',

            'mpesa',
            'vodacom',
            'vodacom-mpesa' => 'Mpesa',

            default => throw new RuntimeException(
                "Unsupported MockPay MNO provider: {$provider}"
            ),
        };
    }

    private function normalizeStatus(
        array $body,
        bool $success
    ): string {
        $status = $body['status'] ?? null;

        if (
            is_string($status)
            && $status !== ''
        ) {
            return strtolower($status);
        }

        return $success
            ? 'processing'
            : 'failed';
    }

    private function stringValue(
        mixed $value
    ): ?string {
        if (
            is_string($value)
            && $value !== ''
        ) {
            return $value;
        }

        if (
            is_int($value)
            || is_float($value)
        ) {
            return (string) $value;
        }

        return null;
    }
}
