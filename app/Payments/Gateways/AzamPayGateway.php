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

class AzamPayGateway implements PaymentGatewayInterface
{
    private const TOKEN_CACHE_KEY = 'payments.azampay.access_token';

    public function collect(
        DepositData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        $token = $this->accessToken();

        $response = $this->http()
            ->acceptJson()
            ->asJson()
            ->withToken($token)
            ->post('/azampay/mno/checkout', [
                'accountNumber' => $data->phoneNumber,
                'amount'        => (string) $data->amount, // AzamPay mara nyingi inahitaji amount kama string au number maalum
                'currency'      => $data->currency,
                'provider'      => $this->normalizeProvider($data->operator),
                'externalId'    => (string) $transaction->reference,
            ]);

        $rawBody = $response->body();
        $body = $response->json();

        // Kama response ni empty au sio JSON
        if (empty($rawBody) || ! is_array($body)) {
            Log::warning('AzamPay returned non-JSON/empty response', [
                'status' => $response->status(),
                'headers' => $response->headers(),
                'body' => $rawBody,
                'reference' => $transaction->reference
            ]);

            return new PaymentGatewayResult(
                success: false,
                status: 'processing', // Usiweke 'failed' maana malipo yanaweza kuwa yameingia
                providerReference: null,
                providerTransactionId: null,
                message: 'AzamPay returned an empty or invalid response. Pending callback/verification.',
                data: [
                    'http_status' => $response->status(),
                    'raw_body' => $rawBody
                ]
            );
        }

        $success = (bool) (
            $body['success']
            ?? $response->successful()
        );

        $providerReference =
            $this->extractProviderReference($body);

        $providerTransactionId =
            $this->extractProviderTransactionId($body);

        return new PaymentGatewayResult(
            success: $success,
            status: $this->normalizeStatus(
                $body,
                $success
            ),
            providerReference: $providerReference,
            providerTransactionId: $providerTransactionId,
            message: $body['message']
                ?? $body['msg']
                ?? $response->reason(),
            data: $body,
        );
    }

    public function payout(
        WithdrawalData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new RuntimeException(
            'AzamPay payout is not implemented yet.'
        );
    }

    public function checkStatus(
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new RuntimeException(
            'AzamPay payment status is not implemented yet.'
        );
    }


    public function verifyWebhook(
    array $payload,
    ?string $signature = null,
): PaymentGatewayResult {
    if (
        ! is_string($signature)
        || trim($signature) === ''
    ) {
        return new PaymentGatewayResult(
            success: false,
            status: 'invalid_signature',
            message: 'AzamPay webhook signature is missing.',
            data: $payload,
        );
    }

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

    if (
        $utilityReference === ''
        || $externalReference === ''
        || $transactionStatus === ''
        || $operator === ''
    ) {
        return new PaymentGatewayResult(
            success: false,
            status: 'invalid_payload',
            message: 'Required AzamPay webhook fields are missing.',
            data: $payload,
        );
    }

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
            message: 'AzamPay webhook signature is not valid Base64.',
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
            message: 'AzamPay webhook signature verification failed.',
            data: $payload,
        );
    }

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

    return new PaymentGatewayResult(
    success: $success,
    status: $status,
    providerReference:
        $utilityReference !== ''
            ? $utilityReference
            : null,
    providerTransactionId:
        isset($payload['transid'])
            ? (string) $payload['transid']
            : null,
    message: $success
        ? 'AzamPay webhook verified successfully.'
        : 'AzamPay webhook verified, but payment was not successful.',
    data: $payload,
);
}

private function publicKey(): string
{
    return Cache::remember(
        'payments.azampay.public_key',
        now()->addHours(24),
        function (): string {
            $response = $this->http()
                ->get('/azampay/v1/public-key', [
                    'format' => 'Pem',
                ]);

            if (! $response->successful()) {
                throw new RuntimeException(
                    'Unable to retrieve AzamPay public key.'
                );
            }

            $body = $response->json();

            $key =
                $body['data']
                ?? $body['publicKey']
                ?? $body['public_key']
                ?? null;

            if (
                ! is_string($key)
                || trim($key) === ''
            ) {
                throw new RuntimeException(
                    'AzamPay public key was not returned.'
                );
            }

            return $key;
        }
    );
}

    private function accessToken(): string
{
    $cachedToken = Cache::get(
        self::TOKEN_CACHE_KEY
    );

    if (
        is_string($cachedToken)
        && $cachedToken !== ''
    ) {
        return $cachedToken;
    }

    $authUrl = rtrim(
        (string) config(
            'services.payments.providers.azampay.auth_url'
        ),
        '/'
    );

    if ($authUrl === '') {
        throw new RuntimeException(
            'AzamPay auth URL is not configured.'
        );
    }

    $url = $authUrl . '/AppRegistration/GenerateToken';

    $response = Http::asJson()
        ->acceptJson()
        ->connectTimeout(
            (int) config(
                'services.payments.providers.azampay.connect_timeout',
                10
            )
        )
        ->timeout(
            (int) config(
                'services.payments.providers.azampay.timeout',
                30
            )
        )
        ->post($url, [
            'appName' => config(
                'services.payments.providers.azampay.app_name'
            ),

            'clientId' => config(
                'services.payments.providers.azampay.client_id'
            ),

            'clientSecret' => config(
                'services.payments.providers.azampay.client_secret'
            ),
        ]);

    if (! $response->successful()) {
        throw new RuntimeException(
            'AzamPay token generation failed. HTTP '
            . $response->status()
            . ': '
            . $response->body()
        );
    }

    $body = $response->json();

    if (! is_array($body)) {
        throw new RuntimeException(
            'AzamPay token response is not valid JSON.'
        );
    }

    if (($body['success'] ?? false) !== true) {
        throw new RuntimeException(
            'AzamPay token generation was unsuccessful: '
            . ($body['message'] ?? 'Unknown error.')
        );
    }

    $token =
        $body['data']['accessToken']
        ?? null;

    if (
        ! is_string($token)
        || trim($token) === ''
    ) {
        throw new RuntimeException(
            'AzamPay access token was not returned.'
        );
    }

    $expiresIn = (int) (
        $body['data']['expire']
        ?? 3600
    );

    $cacheSeconds = max(
        60,
        $expiresIn - 60
    );

    Cache::put(
        self::TOKEN_CACHE_KEY,
        $token,
        now()->addSeconds($cacheSeconds)
    );

    return $token;
}

    private function http(): PendingRequest
    {
        return Http::asJson()
            ->acceptJson()
            ->connectTimeout(
                (int) config(
                    'services.payments.providers.azampay.connect_timeout',
                    10
                )
            )
            ->timeout(
                (int) config(
                    'services.payments.providers.azampay.timeout',
                    30
                )
            )
            ->baseUrl(
                rtrim(
                    config(
                        'services.payments.providers.azampay.api_url'
                    ),
                    '/'
                )
            );
    }

    private function normalizeProvider(string $provider): string
{
    return match (strtolower(trim($provider))) {
        'airtel', 'airtel-money' => 'Airtel',
        'tigo', 'tigo-pesa' => 'Tigo',
        'halotel', 'halopesa', 'halo-pesa' => 'Halopesa',
        'azampesa', 'azam-pesa' => 'Azampesa',
        'mpesa', 'vodacom', 'vodacom-mpesa' => 'Mpesa',

        default => throw new RuntimeException(
            "Unsupported AzamPay MNO provider: {$provider}"
        ),
    };
}

    private function extractProviderReference(
        array $body
    ): ?string {
        return $this->stringValue(
            $body['transactionId']
                ?? $body['transaction_id']
                ?? $body['data']['transactionId']
                ?? $body['data']['transaction_id']
                ?? $body['data']['referenceId']
                ?? $body['data']['ReferenceID']
                ?? null
        );
    }

    private function extractProviderTransactionId(
        array $body
    ): ?string {
        return $this->stringValue(
            $body['transactionId']
                ?? $body['transaction_id']
                ?? $body['data']['transactionId']
                ?? $body['data']['transaction_id']
                ?? null
        );
    }

    private function normalizeStatus(
        array $body,
        bool $success
    ): string {
        $status = $body['status']
            ?? $body['transactionStatus']
            ?? $body['transactionstatus']
            ?? $body['data']['status']
            ?? null;

        if (is_string($status) && $status !== '') {
            return strtolower($status);
        }

        if ($success) {
            return 'processing';
        }

        return 'failed';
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