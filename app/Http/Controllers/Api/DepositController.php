<?php

namespace App\Http\Controllers\Api;

use App\Domain\Wallet\Actions\DepositWallet;
use App\Domain\Wallet\DTOs\DepositData;
use App\Domain\Wallet\Services\IdempotencyService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wallet\DepositRequest;
use App\Payments\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;

final class DepositController extends Controller
{
    public function __construct(
        private readonly DepositWallet $depositWallet,
        private readonly PaymentService $paymentService,
        private readonly IdempotencyService $idempotencyService,
    ) {
    }

    public function store(
        DepositRequest $request,
    ): JsonResponse {
        $user = $request->user();

        $idempotencyKey = trim(
            (string) $request->header('Idempotency-Key')
        );

        if ($idempotencyKey === '') {
            throw new RuntimeException(
                'Idempotency-Key header is required.'
            );
        }

        /*
         * Pre-idempotency validation.
         *
         * These checks do not create financial state,
         * therefore an invalid request must not consume
         * the idempotency key.
         */
        $walletId = (int) $request->validated('wallet_id');

        $wallet = $user->wallets()
            ->whereKey($walletId)
            ->first();

        abort_unless(
            $wallet,
            404,
            'Wallet not found.'
        );

        $data = new DepositData(
            amount: (string) $request->validated('amount'),
            currency: (string) $request->validated('currency'),
            phoneNumber: (string) $request->validated('phone_number'),
            provider: (string) $request->validated('provider'),
            operator: (string) $request->validated('operator'),
        );

        /*
         * Idempotency starts only after request-level
         * and wallet ownership validation has passed.
         */
        $replay = $this->idempotencyService->begin(
            user: $user,
            key: $idempotencyKey,
            endpoint: 'wallet.deposit',
            request: $request,
        );

        if ($replay !== null) {
            return $replay;
        }

        try {
            /*
             * Creates the pending financial transaction.
             *
             * No external provider call happens here.
             */
            $transaction = $this->depositWallet->handle(
                walletId: $wallet->id,
                data: $data,
            );
        } catch (InvalidArgumentException $e) {
            /*
             * No transaction was created.
             *
             * The idempotency key can safely be reused.
             */
            $this->idempotencyService->release(
                user: $user,
                key: $idempotencyKey,
            );

            throw $e;
        }

        /*
         * From this point onward the request owns a real
         * financial transaction.
         *
         * We must NOT release the idempotency key anymore.
         */
        $this->idempotencyService->attachTransaction(
            user: $user,
            key: $idempotencyKey,
            transactionId: $transaction->id,
        );

        /*
         * Provider interaction happens outside the database
         * transaction.
         *
         * PaymentService handles unknown provider outcomes.
         */
        $attempt = $this->paymentService->collect(
            data: $data,
            transaction: $transaction,
        );

        $transaction = $transaction->fresh();

        $responseBody = [
            'success' => true,
            'message' => 'Deposit request submitted successfully.',
            'data' => [
                'transaction' => [
                    'id' => $transaction->id,
                    'reference' => $transaction->reference,
                    'type' => $transaction->type->value,
                    'amount' => (string) $transaction->amount,
                    'currency' => $transaction->currency->value,
                    'status' => $transaction->status->value,
                ],
                'payment_attempt' => [
                    'id' => $attempt->id,
                    'provider' => $attempt->provider,
                    'status' => $attempt->status->value,
                    'provider_reference' =>
                        $attempt->provider_reference,
                ],
            ],
        ];

        /*
         * Persist the exact response that future retries
         * must receive.
         */
        $this->idempotencyService->complete(
            user: $user,
            key: $idempotencyKey,
            statusCode: 201,
            responseBody: $responseBody,
            transactionId: $transaction->id,
        );

        return response()->json(
            $responseBody,
            201,
        );
    }
}