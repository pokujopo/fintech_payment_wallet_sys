<?php

namespace App\Core\Payment\Services;

use App\Core\Transaction\Actions\ReleaseWithdrawal;
use App\Core\Transaction\Actions\SettlePayment;
use App\Core\Transaction\Actions\SettleWithdrawal;
use App\Core\Payment\DTOs\PaymentGatewayResult;
use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\PaymentAttempt;
use App\Models\ProviderTransaction;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PaymentReconciliationService
{
    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
        private readonly SettlePayment $settlePayment,
        private readonly SettleWithdrawal $settleWithdrawal,
        private readonly ReleaseWithdrawal $releaseWithdrawal,
    ) {
    }

    public function reconcile(
        PaymentAttempt $attempt,
    ): PaymentAttempt {
        /*
         * Always reload the latest database state.
         */
        $attempt = $attempt->fresh(['transaction']);

        if (! $attempt) {
            throw new RuntimeException(
                'Payment attempt was not found.'
            );
        }

        $transaction = $attempt->transaction;

        if (! $transaction) {
            throw new RuntimeException(
                'Transaction for payment attempt was not found.'
            );
        }

        /*
         * Already finalized.
         *
         * Never ask the provider again.
         */
        if (
            $attempt->status
                === PaymentAttemptStatus::SUCCESSFUL
            || $attempt->status
                === PaymentAttemptStatus::FAILED
            || $transaction->status
                === TransactionStatus::COMPLETED
            || $transaction->status
                === TransactionStatus::FAILED
        ) {
            return $attempt;
        }

        /*
         * A provider status inquiry requires a provider
         * transaction reference.
         *
         * IMPORTANT:
         *
         * Never call collect() or payout() again here.
         *
         * Reconciliation is READ-ONLY against the provider.
         */
        if (
            ! is_string($attempt->provider_reference)
            || trim($attempt->provider_reference) === ''
        ) {
            throw new RuntimeException(
                'Payment cannot be reconciled because provider_reference is missing.'
            );
        }

        /*
         * Resolve the provider adapter.
         */
        $gateway = $this->gatewayManager->resolve(
            $attempt->provider,
        );

        /*
         * Ask the provider for the current status.
         *
         * No money movement is initiated here.
         */
        $result = $gateway->checkStatus($attempt);

        /*
         * Persist provider state and perform any required
         * financial transition in a short database transaction.
         */
        return DB::transaction(function () use (
            $attempt,
            $result,
        ) {
            $lockedAttempt = PaymentAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            $transaction = Transaction::query()
                ->whereKey($lockedAttempt->transaction_id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * A webhook may have completed the transaction
             * while the provider status request was running.
             *
             * Never perform settlement twice.
             */
            if (
                $lockedAttempt->status
                    === PaymentAttemptStatus::SUCCESSFUL
                || $lockedAttempt->status
                    === PaymentAttemptStatus::FAILED
                || $transaction->status
                    === TransactionStatus::COMPLETED
                || $transaction->status
                    === TransactionStatus::FAILED
            ) {
                return $lockedAttempt->fresh();
            }

            $status = $this->mapAttemptStatus(
                $result->status,
            );

            $lockedAttempt->update([
                'provider_reference' =>
                    $result->providerReference
                    ?? $lockedAttempt->provider_reference,

                'status' => $status,

                'response' => $result->data,

                'error_message' => $result->success
                    ? null
                    : $result->message,

                'completed_at' =>
                    $this->isFinalStatus($status)
                        ? now()
                        : null,
            ]);

            /*
             * PROVIDER SUCCESS
             */
            if ($this->isSuccessfulStatus($result->status)) {
                $this->handleSuccess(
                    attempt: $lockedAttempt->fresh(),
                    transaction: $transaction,
                    result: $result,
                );

                return $lockedAttempt->fresh();
            }

            /*
             * PROVIDER FAILED
             */
            if ($this->isFailedStatus($result->status)) {
                $this->handleFailure(
                    attempt: $lockedAttempt->fresh(),
                    transaction: $transaction,
                );

                return $lockedAttempt->fresh();
            }

            /*
             * PROVIDER STILL PROCESSING
             *
             * Do not release wallet money.
             * Do not create ledger entries.
             */
            $lockedAttempt->update([
                'status' =>
                    PaymentAttemptStatus::PROCESSING,

                'completed_at' => null,
            ]);

            $transaction->update([
                'status' =>
                    TransactionStatus::PROCESSING,
            ]);

            return $lockedAttempt->fresh();
        });
    }

    private function handleSuccess(
        PaymentAttempt $attempt,
        Transaction $transaction,
        PaymentGatewayResult $result,
    ): void {
        /*
         * Keep provider transaction history synchronized.
         */
        $this->recordProviderTransaction(
            transaction: $transaction,
            result: $result,
            provider: $attempt->provider,
        );

        /*
         * Deposit settlement:
         *
         * DR PROVIDER_CLEARING
         * CR USER_WALLET
         */
        if (
            $transaction->type
            === TransactionType::DEPOSIT
        ) {
            $this->settlePayment->handle(
                $attempt->fresh(),
            );

            return;
        }

        /*
         * Withdrawal settlement:
         *
         * DR WITHDRAWAL_PENDING
         * CR PROVIDER_CLEARING
         *
         * Wallet balance is NOT decreased again.
         */
        if (
            $transaction->type
            === TransactionType::WITHDRAWAL
        ) {
            $this->settleWithdrawal->handle(
                $attempt->fresh(),
            );

            return;
        }

        throw new RuntimeException(
            "Unsupported transaction type [{$transaction->type->value}] for successful reconciliation."
        );
    }

    private function handleFailure(
        PaymentAttempt $attempt,
        Transaction $transaction,
    ): void {
        /*
         * Withdrawal:
         *
         * Amount was already reserved from wallet.
         *
         * Therefore failure MUST release it.
         */
        if (
            $transaction->type
            === TransactionType::WITHDRAWAL
        ) {
            $this->releaseWithdrawal->handle(
                $attempt->fresh(),
            );

            return;
        }

        /*
         * Deposit:
         *
         * Wallet was never credited because the provider
         * failed before settlement.
         */
        if (
            $transaction->type
            === TransactionType::DEPOSIT
        ) {
            $attempt->update([
                'status' =>
                    PaymentAttemptStatus::FAILED,

                'completed_at' => now(),
                'error_message' => null,
            ]);

            $transaction->update([
                'status' =>
                    TransactionStatus::FAILED,
            ]);

            return;
        }

        throw new RuntimeException(
            "Unsupported transaction type [{$transaction->type->value}] for failed reconciliation."
        );
    }

    private function mapAttemptStatus(
        string $status,
    ): PaymentAttemptStatus {
        return match (strtolower(trim($status))) {
            'success',
            'successful',
            'completed',
            'complete',
            'settled' =>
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

    private function isSuccessfulStatus(
        string $status,
    ): bool {
        return in_array(
            strtolower(trim($status)),
            [
                'success',
                'successful',
                'completed',
                'complete',
                'settled',
            ],
            true,
        );
    }

    private function isFailedStatus(
        string $status,
    ): bool {
        return in_array(
            strtolower(trim($status)),
            [
                'failed',
                'failure',
                'cancelled',
                'canceled',
            ],
            true,
        );
    }

    private function isFinalStatus(
        PaymentAttemptStatus $status,
    ): bool {
        return in_array(
            $status,
            [
                PaymentAttemptStatus::SUCCESSFUL,
                PaymentAttemptStatus::FAILED,
            ],
            true,
        );
    }

    private function recordProviderTransaction(
        Transaction $transaction,
        PaymentGatewayResult $result,
        string $provider,
    ): void {
        if (
            ! $result->providerReference
        ) {
            return;
        }

        ProviderTransaction::updateOrCreate(
            [
                'provider' =>
                    strtolower($provider),

                'provider_reference' =>
                    $result->providerReference,
            ],
            [
                'transaction_id' =>
                    $transaction->id,

                'provider_transaction_id' =>
                    $result->providerTransactionId,

                'provider_status' =>
                    $result->status,

                'amount' =>
                    $transaction->amount,

                'currency' =>
                    $transaction->currency,

                'metadata' =>
                    $result->data,
            ],
        );
    }
}