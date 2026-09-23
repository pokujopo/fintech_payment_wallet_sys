<?php

namespace App\Http\Controllers\Api;

use App\Application\Authorization\Context\WalletAuthorizationContext;
use App\Application\Authorization\Policies\WalletAccessPolicy;
use App\Core\Payment\Services\PaymentService;
use App\Core\Shared\Idempotency\Contracts\IdempotencyContract;
use App\Core\Wallet\Actions\DepositWallet;
use App\Core\Wallet\Actions\TransferMoney;
use App\Core\Wallet\Actions\WithdrawalWallet;
use App\Core\Wallet\DTOs\DepositData;
use App\Core\Wallet\DTOs\TransferData;
use App\Core\Wallet\DTOs\WithdrawalData;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class WalletController
{
    public function __construct(
        private readonly DepositWallet $depositWallet,
        private readonly WithdrawalWallet $withdrawalWallet,
        private readonly PaymentService $paymentService,
        private readonly TransferMoney $transferMoney,
        private readonly IdempotencyContract $idempotency,
        private readonly WalletAccessPolicy $walletAccessPolicy,
    ) {
    }

    public function deposit(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'wallet_id' => [
                'required',
                'integer',
                'exists:wallets,id',
            ],

            'amount' => [
                'required',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],

            'currency' => [
                'required',
                'string',
                'size:3',
                'in:TZS',
            ],

            'phone_number' => [
                'required',
                'string',
                'regex:/^255\d{9}$/',
            ],

            'provider' => [
                'required',
                'string',
                'in:azampay,clickpesa,selcom,mockpay',
            ],

            'operator' => [
                'required',
                'string',
                'in:vodacom,airtel,tigo,halotel,azampesa',
            ],
        ]);

        $wallet = Wallet::query()->find(
            (int) $validated['wallet_id']
        );

        abort_unless(
            $wallet,
            Response::HTTP_NOT_FOUND,
            'Wallet not found.'
        );

        $this->walletAccessPolicy->authorize(
            $user,
            new WalletAuthorizationContext($wallet),
        );

        $idempotencyKey = trim(
            (string) $request->header('Idempotency-Key')
        );

        if ($idempotencyKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'Idempotency-Key header is required.',
            ], Response::HTTP_BAD_REQUEST);
        }

        if (strlen($idempotencyKey) > 128) {
            return response()->json([
                'success' => false,
                'message' => 'Idempotency-Key is too long.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $replay = $this->idempotency->begin(
            user: $user,
            key: $idempotencyKey,
            endpoint: $request->path(),
            request: $request,
        );

        if ($replay !== null) {
            return $replay;
        }

        try {
            $data = new DepositData(
                amount: (string) $validated['amount'],
                currency: strtoupper(
                    (string) $validated['currency']
                ),
                phoneNumber: (string) $validated['phone_number'],
                provider: strtolower(
                    (string) $validated['provider']
                ),
                operator: strtolower(
                    (string) $validated['operator']
                ),
            );

            $transaction = $this->depositWallet->handle(
                walletId: $wallet->id,
                data: $data,
            );

            $attempt = $this->paymentService->collect(
                data: $data,
                transaction: $transaction,
            );

            $transaction = $transaction->fresh();

            $response = [
                'success' => true,
                'message' => 'Deposit request submitted successfully.',
                'data' => [
                    'transaction' => [
                        'id' => $transaction->id,
                        'reference' => $transaction->reference,
                        'type' => $transaction->type->value,
                        'amount' => $transaction->amount,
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

            $this->idempotency->complete(
                user: $user,
                key: $idempotencyKey,
                statusCode: Response::HTTP_OK,
                responseBody: $response,
                transactionId: $transaction->id,
            );

            return response()->json(
                $response,
                Response::HTTP_OK,
            );
        } catch (Throwable $e) {
            report($e);

            $response = [
                'success' => false,
                'message' => 'Unable to process deposit request.',
            ];

            $this->idempotency->complete(
                user: $user,
                key: $idempotencyKey,
                statusCode: Response::HTTP_INTERNAL_SERVER_ERROR,
                responseBody: $response,
            );

            return response()->json(
                $response,
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        }
    }

    public function withdraw(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'wallet_id' => [
                'required',
                'integer',
                'exists:wallets,id',
            ],

            'amount' => [
                'required',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],

            'currency' => [
                'required',
                'string',
                'size:3',
                'in:TZS',
            ],

            'phone_number' => [
                'required',
                'string',
                'regex:/^255\d{9}$/',
            ],

            'provider' => [
                'required',
                'string',
                'in:azampay,clickpesa,selcom,mockpay',
            ],

            'operator' => [
                'required',
                'string',
                'in:vodacom,airtel,tigo,halotel,azampesa',
            ],

            'description' => [
                'nullable',
                'string',
                'max:500',
            ],
        ]);

        $wallet = Wallet::query()->find(
            (int) $validated['wallet_id']
        );

        abort_unless(
            $wallet,
            Response::HTTP_NOT_FOUND,
            'Wallet not found.'
        );

        $this->walletAccessPolicy->authorize(
            $user,
            new WalletAuthorizationContext($wallet),
        );

        $idempotencyKey = trim(
            (string) $request->header('Idempotency-Key')
        );

        if ($idempotencyKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'Idempotency-Key header is required.',
            ], Response::HTTP_BAD_REQUEST);
        }

        if (strlen($idempotencyKey) > 128) {
            return response()->json([
                'success' => false,
                'message' => 'Idempotency-Key is too long.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $replay = $this->idempotency->begin(
            user: $user,
            key: $idempotencyKey,
            endpoint: $request->path(),
            request: $request,
        );

        if ($replay !== null) {
            return $replay;
        }

        try {
            $data = new WithdrawalData(
                walletId: $wallet->id,
                amount: (string) $validated['amount'],
                currency: strtoupper(
                    (string) $validated['currency']
                ),
                phoneNumber: (string) $validated['phone_number'],
                provider: strtolower(
                    (string) $validated['provider']
                ),
                operator: strtolower(
                    (string) $validated['operator']
                ),
                description: $validated['description'] ?? null,
            );

            $transaction = $this->withdrawalWallet->execute(
                data: $data,
                initiatedBy: $user->id,
            );

            $attempt = $this->paymentService->payout(
                data: $data,
                transaction: $transaction,
            );

            $transaction = $transaction->fresh();

            $response = [
                'success' => true,
                'message' =>
                    'Withdrawal request submitted successfully.',
                'data' => [
                    'transaction' => [
                        'id' => $transaction->id,
                        'reference' => $transaction->reference,
                        'type' => $transaction->type->value,
                        'amount' => $transaction->amount,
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

            $this->idempotency->complete(
                user: $user,
                key: $idempotencyKey,
                statusCode: Response::HTTP_OK,
                responseBody: $response,
                transactionId: $transaction->id,
            );

            return response()->json(
                $response,
                Response::HTTP_OK,
            );
        } catch (Throwable $e) {
            report($e);

            $response = [
                'success' => false,
                'message' =>
                    'Unable to process withdrawal request.',
            ];

            $this->idempotency->complete(
                user: $user,
                key: $idempotencyKey,
                statusCode: Response::HTTP_INTERNAL_SERVER_ERROR,
                responseBody: $response,
            );

            return response()->json(
                $response,
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        }
    }

    public function transfer(
        Request $request,
    ): JsonResponse {
        $user = $request->user();

        $validated = $request->validate([
            'receiver_wallet_id' => [
                'required',
                'integer',
                'exists:wallets,id',
            ],

            'amount' => [
                'required',
                'string',
                'regex:/^\d+(\.\d{1,4})?$/',
            ],

            'currency' => [
                'required',
                'string',
                'size:3',
                'in:TZS',
            ],

            'description' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        /*
         * Idempotency is required for money movement.
         */
        $idempotencyKey = trim(
            (string) $request->header('Idempotency-Key')
        );

        if ($idempotencyKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'Idempotency-Key header is required.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (strlen($idempotencyKey) > 128) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Idempotency-Key must not exceed 128 characters.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $endpoint = $request->route()->getName()
            ?? $request->path();

        /*
         * Replay an already completed request.
         *
         * If this returns a response, do not execute
         * the transfer again.
         */
        $existingResponse = $this->idempotency->begin(
            user: $user,
            key: $idempotencyKey,
            endpoint: $endpoint,
            request: $request,
        );

        if ($existingResponse !== null) {
            return $existingResponse;
        }

        try {
            /*
             * The authenticated user determines the sender.
             *
             * Never trust sender_wallet_id from the client.
             */
            $senderWallet = $user->wallets()
                ->where(
                    'currency',
                    $validated['currency']
                )
                ->first();

            if (! $senderWallet) {
                throw new RuntimeException(
                    'Sender wallet not found.'
                );
            }

            $data = new TransferData(
                receiverWalletId: (int) $validated['receiver_wallet_id'],
                amount: $validated['amount'],
                currency: strtoupper(
                    $validated['currency']
                ),
                description: $validated['description'] ?? null,
            );

            $transaction = $this->transferMoney->execute(
                data: $data,
                senderWalletId: $senderWallet->id,
                initiatedBy: $user->id,
            );

            $responseBody = [
                'success' => true,
                'message' => 'Transfer completed successfully.',
                'data' => [
                    'transaction' => [
                        'id' => $transaction->id,
                        'reference' => $transaction->reference,
                        'type' => $transaction->type->value,
                        'amount' => $transaction->amount,
                        'currency' => $transaction->currency->value,
                        'status' => $transaction->status->value,
                        'description' => $transaction->description,
                    ],
                ],
            ];

            $this->idempotency->complete(
                user: $user,
                key: $idempotencyKey,
                statusCode: Response::HTTP_OK,
                responseBody: $responseBody,
                transactionId: $transaction->id,
            );

            return response()->json(
                $responseBody,
                Response::HTTP_OK,
            );
        } catch (Throwable $e) {
            report($e);

            $this->idempotency->release(
                user: $user,
                key: $idempotencyKey,
            );

            return response()->json([
                'success' => false,
                'message' => $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Transfer could not be completed.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}