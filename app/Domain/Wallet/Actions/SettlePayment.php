<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Contracts\LedgerContract;
use App\Domain\Wallet\Contracts\WalletContract;
use App\Enums\AccountType;
use App\Enums\PaymentAttemptStatus;
use App\Models\Account;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SettlePayment
{
    public function __construct(
        private readonly WalletContract $walletService,
        private readonly LedgerContract $ledgerService,
    ) {
    }

    public function handle(
        PaymentAttempt $attempt,
    ): Transaction {
        return DB::transaction(function () use ($attempt) {

            /*
             * 1. Lock payment attempt.
             */
            $attempt = PaymentAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * 2. Lock internal transaction.
             */
            $transaction = Transaction::query()
                ->whereKey($attempt->transaction_id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * 3. Idempotency protection.
             *
             * If this payment was already settled,
             * never post the ledger again.
             */
            if ($transaction->status === 'completed') {
                return $transaction;
            }

            /*
             * 4. Provider must have confirmed success.
             */
            if (
                $attempt->status !== PaymentAttemptStatus::SUCCESSFUL
            ) {
                throw new RuntimeException(
                    'Payment attempt is not successful.'
                );
            }

            /*
             * 5. Read wallet ID stored during deposit creation.
             */
            $metadata = $transaction->metadata ?? [];

            $walletId = $metadata['wallet_id'] ?? null;

            if (! is_numeric($walletId)) {
                throw new RuntimeException(
                    'Wallet ID is missing from transaction metadata.'
                );
            }

            /*
             * 6. Lock wallet.
             */
            $wallet = $this->walletService->lock(
                (int) $walletId
            );

            $this->walletService->ensureActive($wallet);

            /*
             * 7. Normalize currency values.
             *
             * Wallet currency may be an enum because of
             * the model cast.
             *
             * Transaction currency is also an enum.
             */
            $walletCurrency = $wallet->currency->value;
            $transactionCurrency = $transaction->currency->value;

            /*
             * 8. Currency protection.
             */
            if ($walletCurrency !== $transactionCurrency) {
                throw new RuntimeException(
                    'Wallet currency does not match transaction currency.'
                );
            }

            /*
             * 9. Lock user's wallet accounting account.
             */
            $walletAccount = Account::query()
                ->where('wallet_id', $wallet->id)
                ->where('currency', $transactionCurrency)
                ->lockForUpdate()
                ->first();

            if (! $walletAccount) {
                throw new RuntimeException(
                    'Wallet accounting account not found.'
                );
            }

            /*
             * 10. Find provider clearing account.
             *
             * Example:
             *
             * MOCKPAY_CLEARING_TZS
             */
            $provider = strtoupper(
                (string) $attempt->provider
            );

            $clearingAccount = Account::query()
                ->where(
                    'code',
                    $provider . '_CLEARING_' . $transactionCurrency
                )
                ->where(
                    'type',
                    AccountType::CLEARING
                )
                ->lockForUpdate()
                ->first();

            if (! $clearingAccount) {
                throw new RuntimeException(
                    'Provider clearing account not found.'
                );
            }

            /*
             * 11. Post double-entry ledger.
             *
             * Provider clearing:
             *      DEBIT
             *
             * User wallet:
             *      CREDIT
             */
            $this->ledgerService->post(
                transaction: $transaction,
                debitAccount: $clearingAccount,
                creditAccount: $walletAccount,
                amount: (string) $transaction->amount,
            );

            /*
             * 12. Increase wallet balance.
             */
            $this->walletService->increaseBalance(
                $wallet,
                (string) $transaction->amount,
            );

            /*
             * 13. Mark transaction completed.
             */
            $transaction->update([
                'status' => 'completed',

                'metadata' => array_merge(
                    $metadata,
                    [
                        'settled' => true,

                        'settled_at' =>
                            now()->toISOString(),

                        'provider' =>
                            $attempt->provider,

                        'provider_reference' =>
                            $attempt->provider_reference,
                    ]
                ),
            ]);

            /*
             * 14. Mark payment attempt successful/completed.
             */
            $attempt->update([
                'status' =>
                    PaymentAttemptStatus::SUCCESSFUL,

                'completed_at' => now(),
            ]);

            return $transaction->fresh();
        });
    }
}