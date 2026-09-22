<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Contracts\LedgerContract;
use App\Domain\Wallet\Contracts\WalletContract;
use App\Enums\AccountType;
use App\Enums\PaymentAttemptStatus;
use App\Enums\TransactionStatus;
use App\Models\Account;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ReleaseWithdrawal
{
    public function __construct(
        private readonly LedgerContract $ledgerService,
        private readonly WalletContract $walletService,
    ) {
    }

    public function handle(
        PaymentAttempt $attempt,
    ): void {
        DB::transaction(function () use ($attempt) {
            /*
             * Lock attempt.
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
             * Already failed/released.
             *
             * Prevent duplicate refund/release.
             */
            if (
                $transaction->status
                === TransactionStatus::FAILED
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

            $walletId = data_get(
                $transaction->metadata,
                'wallet_id'
            );

            if (! $walletId) {
                throw new RuntimeException(
                    'Withdrawal wallet_id is missing from transaction metadata.'
                );
            }

            /*
             * Lock wallet.
             */
            $wallet = $this->walletService->lock(
                (int) $walletId
            );

            $this->walletService->ensureActive($wallet);

            /*
             * Wallet accounting account.
             */
            $walletAccount = Account::query()
                ->where(
                    'wallet_id',
                    $wallet->id
                )
                ->where(
                    'currency',
                    $currency
                )
                ->lockForUpdate()
                ->first();

            if (! $walletAccount) {
                throw new RuntimeException(
                    'Wallet accounting account not found.'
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
             * Release reserved funds.
             *
             * DR WITHDRAWAL_PENDING
             * CR USER WALLET
             */
            $this->ledgerService->post(
                transaction: $transaction,
                debitAccount: $pendingAccount,
                creditAccount: $walletAccount,
                amount: (string) $transaction->amount,
            );

            /*
             * Return amount to available wallet balance.
             */
            $this->walletService->increaseBalance(
                wallet: $wallet,
                amount: (string) $transaction->amount,
            );

            /*
             * Mark transaction failed.
             */
            $transaction->update([
                'status' => TransactionStatus::FAILED,
            ]);

            /*
             * Mark attempt failed.
             */
            $lockedAttempt->update([
                'status' => PaymentAttemptStatus::FAILED,
                'completed_at' => now(),
            ]);
        });
    }
}