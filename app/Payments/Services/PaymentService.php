<?php

namespace App\Payments\Services;

use App\Domain\Wallet\Contracts\PaymentGatewayInterface;
use App\Domain\Wallet\DTOs\DepositData;
use App\Domain\Wallet\DTOs\PaymentGatewayResult;
use App\Domain\Wallet\DTOs\WithdrawalData;
use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionStatus;
use App\Models\PaymentAttempt;
use App\Models\ProviderTransaction;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
    ) {
    }

    public function collect(
        DepositData $data,
        Transaction $transaction,
    ): PaymentAttempt {
        /*
         * STEP 1
         *
         * Create the payment attempt and move the transaction
         * into processing.
         *
         * IMPORTANT:
         * No provider HTTP request happens inside this transaction.
         */
        $attempt = DB::transaction(function () use (
            $data,
            $transaction,
        ) {
            $attempt = PaymentAttempt::create([
                'transaction_id' => $transaction->id,
                'provider' => strtolower($data->provider),
                'attempt_number' => $this->nextAttemptNumber($transaction),
                'request_reference' => $transaction->reference,
                'status' => PaymentAttemptStatus::PENDING,
                'request' => [
                    'amount' => $data->amount,
                    'currency' => $data->currency,
                    'phone_number' => $data->phoneNumber,
                    'provider' => $data->provider,
                ],
                'started_at' => now(),
            ]);

            $transaction->update([
                'status' => TransactionStatus::PROCESSING,
            ]);

            return $attempt;
        });

        /*
         * STEP 2
         *
         * Provider HTTP call happens AFTER the database transaction
         * has committed.
         */
        try {
            $gateway = $this->gatewayManager->resolve(
                $data->provider,
            );

            $result = $gateway->collect(
                data: $data,
                transaction: $transaction->fresh(),
                attempt: $attempt->fresh(),
            );
        } catch (Throwable $e) {
            /*
             * The provider request outcome is unknown.
             *
             * DO NOT mark it failed automatically.
             * The provider may have accepted the request even though
             * our application did not receive a response.
             *
             * Keep it in PROCESSING so it can be reconciled/callbacked.
             */
            report($e);

            return DB::transaction(function () use (
                $attempt,
                $transaction,
            ) {
                $lockedAttempt = PaymentAttempt::query()
                    ->whereKey($attempt->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedTransaction = Transaction::query()
                    ->whereKey($transaction->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * A webhook may have already completed the payment
                 * while this request was failing.
                 */
                if (
                    $lockedAttempt->status
                    === PaymentAttemptStatus::SUCCESSFUL
                    || $lockedTransaction->status
                    === TransactionStatus::COMPLETED
                ) {
                    return $lockedAttempt->fresh();
                }

                $lockedAttempt->update([
                    'status' => PaymentAttemptStatus::PROCESSING,
                    'error_message' =>
                        'Provider request outcome is unknown. Awaiting callback or reconciliation.',
                ]);

                $lockedTransaction->update([
                    'status' => TransactionStatus::PROCESSING,
                ]);

                return $lockedAttempt->fresh();
            });
        }

        /*
         * STEP 3
         *
         * Persist the provider response in a SHORT transaction.
         */
        return DB::transaction(function () use (
            $attempt,
            $transaction,
            $result,
            $data,
        ) {
            $lockedAttempt = PaymentAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedTransaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Webhook may have won the race and already settled
             * this payment.
             */
            if (
                $lockedAttempt->status
                === PaymentAttemptStatus::SUCCESSFUL
                || $lockedTransaction->status
                === TransactionStatus::COMPLETED
            ) {
                return $lockedAttempt->fresh();
            }

            $this->updateAttemptFromResult(
                attempt: $lockedAttempt,
                result: $result,
            );

            if (! $result->success) {
                if ($result->status === 'processing') {
                    $lockedTransaction->update([
                        'status' => TransactionStatus::PROCESSING,
                    ]);

                    return $lockedAttempt->fresh();
                }

                $lockedTransaction->update([
                    'status' => TransactionStatus::FAILED,
                ]);

                return $lockedAttempt->fresh();
            }

            $this->recordProviderTransaction(
                transaction: $lockedTransaction,
                result: $result,
                provider: $data->provider,
            );

            return $lockedAttempt->fresh();
        });
    }

    private function updateAttemptFromResult(
        PaymentAttempt $attempt,
        PaymentGatewayResult $result,
    ): void {
        $status = $this->mapAttemptStatus($result->status);

        $attempt->update([
            'provider_reference' => $result->providerReference,
            'status' => $status,
            'response' => $result->data,
            'error_message' => $result->success
                ? null
                : $result->message,
            'completed_at' => $result->success
                ? null
                : now(),
        ]);
    }

    private function recordProviderTransaction(
        Transaction $transaction,
        PaymentGatewayResult $result,
        string $provider,
    ): void {
        if (! $result->providerReference) {
            return;
        }

        ProviderTransaction::updateOrCreate(
            [
                'provider' => strtolower($provider),
                'provider_reference' => $result->providerReference,
            ],
            [
                'transaction_id' => $transaction->id,
                'provider_transaction_id' =>
                    $result->providerTransactionId,
                'provider_status' => $result->status,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'metadata' => $result->data,
            ],
        );
    }

    private function nextAttemptNumber(
        Transaction $transaction,
    ): int {
        return ((int) $transaction
            ->paymentAttempts()
            ->max('attempt_number')) + 1;
    }

    private function mapAttemptStatus(
        string $status,
    ): PaymentAttemptStatus {
        return match (strtolower($status)) {
            'success',
            'successful',
            'completed' =>
                PaymentAttemptStatus::SUCCESSFUL,

            'failed',
            'failure',
            'cancelled',
            'canceled' =>
                PaymentAttemptStatus::FAILED,

            default =>
                PaymentAttemptStatus::PROCESSING,
        };
    }

    public function payout(
    WithdrawalData $data,
    Transaction $transaction,
): PaymentAttempt {
    $attempt = DB::transaction(function () use (
        $data,
        $transaction,
    ) {
        $attempt = PaymentAttempt::create([
            'transaction_id' => $transaction->id,
            'provider' => strtolower($data->provider),
            'attempt_number' => $this->nextAttemptNumber(
                $transaction
            ),
            'request_reference' => $transaction->reference,
            'status' => PaymentAttemptStatus::PENDING,
            'request' => [
                'amount' => $data->amount,
                'currency' => $data->currency,
                'phone_number' => $data->phoneNumber,
                'provider' => $data->provider,
                'operator' => $data->operator,
                'operation' => 'payout',
            ],
            'started_at' => now(),
        ]);

        $transaction->update([
            'status' => TransactionStatus::PROCESSING,
        ]);

        return $attempt;
    });

    try {
        $gateway = $this->gatewayManager->resolve(
            $data->provider
        );

        $result = $gateway->payout(
            data: $data,
            transaction: $transaction->fresh(),
            attempt: $attempt->fresh(),
        );
    } catch (Throwable $e) {
        report($e);

        /*
         * Provider request outcome is unknown.
         *
         * We MUST NOT refund the wallet here.
         *
         * The provider may have received the request
         * even though our HTTP request failed.
         *
         * Wait for callback/reconciliation.
         */
        return DB::transaction(function () use (
            $attempt,
            $transaction,
        ) {
            $lockedAttempt = PaymentAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedTransaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedAttempt->status
                === PaymentAttemptStatus::SUCCESSFUL
                || $lockedTransaction->status
                === TransactionStatus::COMPLETED
            ) {
                return $lockedAttempt->fresh();
            }

            $lockedAttempt->update([
                'status' => PaymentAttemptStatus::PROCESSING,
                'error_message' =>
                    'Provider payout outcome is unknown. Awaiting callback or reconciliation.',
            ]);

            $lockedTransaction->update([
                'status' => TransactionStatus::PROCESSING,
            ]);

            return $lockedAttempt->fresh();
        });
    }

    return DB::transaction(function () use (
        $attempt,
        $transaction,
        $result,
        $data,
    ) {
        $lockedAttempt = PaymentAttempt::query()
            ->whereKey($attempt->id)
            ->lockForUpdate()
            ->firstOrFail();

        $lockedTransaction = Transaction::query()
            ->whereKey($transaction->id)
            ->lockForUpdate()
            ->firstOrFail();

        /*
         * Webhook may have completed the payout
         * while this request was still processing.
         */
        if (
            $lockedAttempt->status
            === PaymentAttemptStatus::SUCCESSFUL
            || $lockedTransaction->status
            === TransactionStatus::COMPLETED
        ) {
            return $lockedAttempt->fresh();
        }

        $this->updateAttemptFromResult(
            attempt: $lockedAttempt,
            result: $result,
        );

        /*
         * Provider explicitly says processing.
         *
         * Funds remain reserved.
         */
        if (
            ! $result->success
            && $result->status === 'processing'
        ) {
            $lockedTransaction->update([
                'status' => TransactionStatus::PROCESSING,
            ]);

            return $lockedAttempt->fresh();
        }

        /*
         * Provider explicitly rejected the payout.
         *
         * IMPORTANT:
         *
         * We do not release funds here inside PaymentService.
         *
         * The same ReleaseWithdrawal action will be used
         * by webhook/reconciliation/business flow.
         */
        if (! $result->success) {
            $lockedTransaction->update([
                'status' => TransactionStatus::FAILED,
            ]);

            return $lockedAttempt->fresh();
        }

        /*
         * Provider accepted the payout.
         *
         * Usually this will still be processing for MockPay.
         * If a provider returns an actual successful final
         * state immediately, record provider transaction.
         */
        $this->recordProviderTransaction(
            transaction: $lockedTransaction,
            result: $result,
            provider: $data->provider,
        );

        return $lockedAttempt->fresh();
    });
}
}