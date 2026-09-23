<?php

namespace App\Core\Payment\Services;

use App\Core\Transaction\Actions\ReleaseWithdrawal;
use App\Core\Transaction\Actions\SettlePayment;
use App\Core\Transaction\Actions\SettleWithdrawal;
use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionType;
use App\Models\PaymentAttempt;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class WebhookService
{
    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
        private readonly SettlePayment $settlePayment,
        private readonly SettleWithdrawal $settleWithdrawal,
        private readonly ReleaseWithdrawal $releaseWithdrawal,
    ) {
    }

    public function handle(
        string $provider,
        array $payload,
        ?string $signature = null,
    ): WebhookEvent {
        return DB::transaction(function () use (
            $provider,
            $payload,
            $signature,
        ) {
            /*
             * 1. Resolve provider gateway.
             */
            $gateway = $this->gatewayManager->resolve($provider);

            /*
             * 2. Verify webhook authenticity.
             */
            $verification = $gateway->verifyWebhook(
                payload: $payload,
                signature: $signature,
            );

            if (
                in_array(
                    $verification->status,
                    [
                        'invalid_signature',
                        'invalid_payload',
                    ],
                    true
                )
            ) {
                throw new RuntimeException(
                    $verification->message
                    ?? 'Invalid webhook.'
                );
            }

            /*
             * 3. Build deterministic event ID.
             */
            $eventId = $this->eventId(
                provider: $provider,
                payload: $payload,
            );

            /*
             * 4. Lock existing webhook event.
             */
            $event = WebhookEvent::query()
                ->where('provider', $provider)
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();

            /*
             * Duplicate event that was already processed.
             */
            if ($event?->status === 'processed') {
                return $event;
            }

            /*
             * 5. Store webhook before financial processing.
             */
            if (! $event) {
                $event = WebhookEvent::create([
                    'provider' => $provider,
                    'event_id' => $eventId,
                    'event_type' =>
                        $payload['transactionstatus']
                        ?? 'unknown',
                    'signature' => $signature,
                    'payload' => $payload,
                    'status' => 'pending',
                ]);
            }

            /*
             * 6. Find internal payment attempt.
             *
             * Primary:
             * provider transaction reference.
             *
             * Recovery:
             * merchant transaction reference.
             */
            $attempt = $this->findAttempt(
                provider: $provider,
                providerReference: $verification->providerReference,
                merchantReference: $payload['utilityref'] ?? null,
            );

            if (! $attempt) {
                $event->update([
                    'status' => 'failed',
                    'error_message' =>
                        'Payment attempt not found.',
                ]);

                throw new RuntimeException(
                    'Payment attempt for webhook was not found.'
                );
            }

            /*
             * 7. Update provider information.
             */
            $attempt->update([
                'provider_reference' =>
                    $verification->providerReference
                    ?? $attempt->provider_reference,

                'status' => $this->mapStatus(
                    $verification->status
                ),

                'response' => $payload,
            ]);

            /*
             * 8. Load transaction.
             */
            $transaction = $attempt->transaction()
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * 9. Successful provider result.
             */
            if (
                $this->isSuccessfulStatus(
                    $verification->status
                )
            ) {
                $this->handleSuccess(
                    attempt: $attempt->fresh(),
                    transactionType: $transaction->type,
                );
            }

            /*
             * 10. Failed provider result.
             */
            elseif (
                $this->isFailedStatus(
                    $verification->status
                )
            ) {
                $this->handleFailure(
                    attempt: $attempt->fresh(),
                    transactionType: $transaction->type,
                );
            }

            /*
             * 11. Provider is still processing.
             */
            else {
                $attempt->update([
                    'status' =>
                        PaymentAttemptStatus::PROCESSING,
                ]);
            }

            /*
             * 12. Mark webhook as processed.
             */
            $event->update([
                'status' => 'processed',
                'processed_at' => now(),
                'error_message' => null,
            ]);

            return $event->fresh();
        });
    }

    private function handleSuccess(
        PaymentAttempt $attempt,
        TransactionType $transactionType,
    ): void {
        /*
         * Deposit:
         *
         * DR PROVIDER_CLEARING
         * CR USER_WALLET
         */
        if ($transactionType === TransactionType::DEPOSIT) {
            $this->settlePayment->handle(
                $attempt->fresh()
            );

            return;
        }

        /*
         * Withdrawal:
         *
         * DR WITHDRAWAL_PENDING
         * CR PROVIDER_CLEARING
         *
         * Wallet balance is NOT changed here.
         * It was already decreased during reservation.
         */
        if ($transactionType === TransactionType::WITHDRAWAL) {
            $this->settleWithdrawal->handle(
                $attempt->fresh()
            );

            return;
        }

        throw new RuntimeException(
            "Unsupported transaction type [{$transactionType->value}] for successful webhook."
        );
    }

    private function handleFailure(
        PaymentAttempt $attempt,
        TransactionType $transactionType,
    ): void {
        /*
         * Withdrawal failure must release
         * the amount reserved from the wallet.
         *
         * DR WITHDRAWAL_PENDING
         * CR USER_WALLET
         *
         * Wallet balance is restored.
         */
        if ($transactionType === TransactionType::WITHDRAWAL) {
            $this->releaseWithdrawal->handle(
                $attempt->fresh()
            );

            return;
        }

        /*
         * Deposit failure does not require
         * wallet reversal because the wallet
         * was never credited during initiation.
         */
        if ($transactionType === TransactionType::DEPOSIT) {
            $attempt->update([
                'status' =>
                    PaymentAttemptStatus::FAILED,

                'completed_at' => now(),
                'error_message' => null,
            ]);

            $attempt->transaction()->update([
                'status' => 'failed',
            ]);

            return;
        }

        throw new RuntimeException(
            "Unsupported transaction type [{$transactionType->value}] for failed webhook."
        );
    }

    private function findAttempt(
        string $provider,
        ?string $providerReference,
        mixed $merchantReference,
    ): ?PaymentAttempt {
        /*
         * Primary lookup:
         *
         * MockPay transid
         *      ↓
         * payment_attempts.provider_reference
         */
        if (
            is_string($providerReference)
            && trim($providerReference) !== ''
        ) {
            $attempt = PaymentAttempt::query()
                ->where('provider', $provider)
                ->where(
                    'provider_reference',
                    trim($providerReference)
                )
                ->lockForUpdate()
                ->first();

            if ($attempt) {
                return $attempt;
            }
        }

        /*
         * Recovery lookup:
         *
         * MockPay utilityref
         *      ↓
         * transactions.reference
         *      ↓
         * payment_attempts.request_reference
         */
        if (
            is_string($merchantReference)
            && trim($merchantReference) !== ''
        ) {
            return PaymentAttempt::query()
                ->where('provider', $provider)
                ->where(
                    'request_reference',
                    trim($merchantReference)
                )
                ->lockForUpdate()
                ->first();
        }

        return null;
    }

    private function eventId(
        string $provider,
        array $payload,
    ): string {
        $identifier =
            $payload['transid']
            ?? $payload['utilityref']
            ?? $payload['externalreference']
            ?? hash(
                'sha256',
                json_encode($payload)
            );

        return $provider . ':' . $identifier;
    }

    private function mapStatus(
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
            true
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
            true
        );
    }
}