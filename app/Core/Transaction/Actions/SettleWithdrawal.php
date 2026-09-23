<?php

namespace App\Core\Transaction\Actions;

use App\Core\Ledger\Contracts\LedgerContract;
use App\Enums\AccountType;
use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionStatus;
use App\Models\Account;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SettleWithdrawal
{
    public function __construct(
        private readonly LedgerContract $ledgerService,
    ) {
    }

    public function handle(
        PaymentAttempt $attempt,
    ): void {
        DB::transaction(function () use ($attempt) {
            /*
             * Lock payment attempt.
             */
            $lockedAttempt = PaymentAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Lock transaction.
             */
            $transaction = Transaction::query()
                ->whereKey($lockedAttempt->transaction_id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Idempotency guard.
             *
             * If webhook/reconciliation reaches here twice,
             * we do not post another ledger transaction.
             */
            if (
                $lockedAttempt->status
                    === PaymentAttemptStatus::SUCCESSFUL
                || $transaction->status
                    === TransactionStatus::COMPLETED
            ) {
                return;
            }

            /*
             * Safety check.
             */
            if (
                $transaction->type->value
                !== 'withdrawal'
            ) {
                throw new RuntimeException(
                    'Payment attempt does not belong to a withdrawal.'
                );
            }

            $currency = $transaction->currency->value;

            /*
             * Get provider clearing account.
             *
             * Example:
             *
             * MOCKPAY_CLEARING_TZS
             */
            $provider = strtoupper(
                (string) $lockedAttempt->provider
            );

            $clearingAccount = Account::query()
                ->where(
                    'code',
                    $provider
                    . '_CLEARING_'
                    . $currency
                )
                ->where(
                    'type',
                    AccountType::CLEARING
                )
                ->where(
                    'currency',
                    $currency
                )
                ->lockForUpdate()
                ->first();

            if (! $clearingAccount) {
                throw new RuntimeException(
                    "Provider clearing account not found for [{$provider}] [{$currency}]."
                );
            }

            /*
             * Withdrawal pending account.
             */
            $pendingAccount = Account::query()
                ->where(
                    'code',
                    'WITHDRAWAL_PENDING_' . $currency
                )
                ->where(
                    'type',
                    AccountType::LIABILITY
                )
                ->where(
                    'currency',
                    $currency
                )
                ->lockForUpdate()
                ->first();

            if (! $pendingAccount) {
                throw new RuntimeException(
                    "Withdrawal pending account not found for [{$currency}]."
                );
            }

            /*
             * Final withdrawal settlement.
             *
             * DR WITHDRAWAL_PENDING
             * CR PROVIDER_CLEARING
             *
             * Wallet balance is NOT decreased here.
             *
             * It was already decreased during reservation.
             */
            $this->ledgerService->post(
                transaction: $transaction,
                debitAccount: $pendingAccount,
                creditAccount: $clearingAccount,
                amount: (string) $transaction->amount,
            );

            /*
             * Mark transaction completed.
             */
            $transaction->update([
                'status' => TransactionStatus::COMPLETED,
            ]);

            /*
             * Mark payment attempt successful.
             */
            $lockedAttempt->update([
                'status' => PaymentAttemptStatus::SUCCESSFUL,
                'completed_at' => now(),
                'error_message' => null,
            ]);
        });
    }
}