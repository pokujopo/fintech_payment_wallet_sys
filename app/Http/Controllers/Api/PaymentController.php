<?php

namespace App\Http\Controllers\Api;

use App\Core\Shared\Idempotency\Contracts\IdempotencyContract;
use App\Core\Wallet\DTOs\DepositData;
use App\Http\Controllers\Controller;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Core\Payment\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function store(
        Request $request,
        PaymentService $paymentService,
        IdempotencyContract $idempotency
    ): JsonResponse {
        $request->validate([
            'type' => [
                'required',
                'in:deposit',
            ],
            'wallet_id' => [
                'required',
                'integer',
            ],
            'amount' => [
                'required',
                'numeric',
                'min:1',
                'regex:/^\d+(?:\.\d{1,4})?$/',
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
                'in:Airtel,Tigo,Halopesa,Azampesa,Mpesa',
            ],
        ]);

        $wallet = Wallet::query()
            ->whereKey($request->integer('wallet_id'))
            ->where(
                'user_id',
                $request->user()->id
            )
            ->where(
                'currency',
                $request->string('currency')
            )
            ->firstOrFail();

        $this->authorize('transact', $wallet);

        $key = $request->header('Idempotency-Key');

        if (!$key) {
            return response()->json([
                'success' => false,
                'message' => 'Idempotency-Key is required.',
            ], 422);
        }

        $replayed = $idempotency->begin(
            $request->user(),
            $key,
            $request->path(),
            $request
        );

        if ($replayed) {
            return $replayed;
        }

        try {
            $transaction = DB::transaction(
                function () use (
                    $request,
                    $wallet
                ) {
                    return Transaction::create([
                        'reference' =>
                            'DEP-' .
                            now()->format('YmdHis') .
                            '-' .
                            Str::upper(
                                Str::random(8)
                            ),

                        'type' => 'deposit',

                        'amount' =>
                            $request->string('amount'),

                        'fee' => '0.0000',

                        'currency' =>
                            $request->string('currency'),

                        'status' => 'pending',

                        'initiated_by' =>
                            $request->user()->id,

                        'description' =>
                            'Wallet deposit',

                        'metadata' => [
                            'wallet_id' =>
                                $wallet->id,

                            'phone_number' =>
                                $request->string(
                                    'phone_number'
                                ),

                            'provider' =>
                                $request->string(
                                    'provider'
                                ),
                        ],
                    ]);
                }
            );

            $data = new DepositData(
                walletId: $wallet->id,
                amount: $transaction->amount,
                currency: $transaction->currency,
                phoneNumber: $request->string(
                    'phone_number'
                )->toString(),
                provider: $request->string(
                    'provider'
                )->toString(),
            );

            /*
             * Provider request.
             */
            $attempt = $paymentService->collect(
                $data,
                $transaction
            );

            $response = [
                'success' => true,
                'data' => [
                    'transaction_reference' =>
                        $transaction->reference,

                    'status' =>
                        $transaction->fresh()
                            ->status
                            ->value,

                    'provider' =>
                        $attempt->provider,

                    'provider_reference' =>
                        $attempt->provider_reference,
                ],
            ];

            $idempotency->complete(
                $request->user(),
                $key,
                202,
                $response,
                $transaction->id
            );

            return response()->json(
                $response,
                202
            );

        } catch (\Throwable $e) {

            report($e);

            $response = [
                'success' => false,
                'message' =>
                    'Payment initiation failed.',
            ];

            $idempotency->complete(
                $request->user(),
                $key,
                500,
                $response
            );

            return response()->json(
                $response,
                500
            );
        }
    }

    public function show(
        Request $request,
        Transaction $transaction
    ): JsonResponse {
        abort_unless(
            $transaction->initiated_by ===
                $request->user()->id,
            403
        );

        return response()->json([
            'success' => true,
            'data' => [
                'reference' =>
                    $transaction->reference,
                'type' =>
                    $transaction->type->value,
                'amount' =>
                    $transaction->amount,
                'fee' =>
                    $transaction->fee,
                'currency' =>
                    $transaction->currency,
                'status' =>
                    $transaction->status->value,
                'created_at' =>
                    $transaction->created_at,
            ],
        ]);
    }

    public function providerStatus(
        Request $request,
        Transaction $transaction,
        PaymentService $paymentService
    ): JsonResponse {
        abort_unless(
            $transaction->initiated_by ===
                $request->user()->id,
            403
        );

        $attempt = $transaction
            ->paymentAttempts()
            ->latest('id')
            ->firstOrFail();

        $result = $paymentService
            ->checkStatus($attempt);

        return response()->json([
            'success' => $result->success,
            'data' => [
                'transaction_reference' =>
                    $transaction->reference,

                'provider' =>
                    $attempt->provider,

                'provider_reference' =>
                    $attempt->provider_reference,

                'status' =>
                    $result->status,

                'message' =>
                    $result->message,
            ],
        ]);
    }
}