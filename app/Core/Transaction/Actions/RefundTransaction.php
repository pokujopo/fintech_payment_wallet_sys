<?php

namespace App\Core\Transaction\Actions;

use App\Core\Ledger\Contracts\LedgerContract;
use App\Core\Wallet\Contracts\WalletContract;
use App\Core\Transaction\Exceptions\InvalidTransactionException;
use App\Core\Transaction\Services\TransactionService;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class RefundTransaction
{
    public function __construct(
        private readonly WalletContract $walletService,
        private readonly LedgerContract $ledgerService,
        private readonly TransactionService $transactionService,
    ) {
    }

    public function execute(
        Transaction $originalTransaction,
        int $walletId,
        Account $refundSourceAccount,
        ?int $initiatedBy = null,
        ?string $reason = null,
    ): Transaction {
        return DB::transaction(function () use (
            $originalTransaction,
            $walletId,
            $refundSourceAccount,
            $initiatedBy,
            $reason,
        ) {
            $original = Transaction::query()
                ->whereKey($originalTransaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($original->status !== TransactionStatus::COMPLETED) {
                throw new InvalidTransactionException(
                    'Only completed transactions can be refunded.'
                );
            }

            if (
                ! in_array(
                    $original->type->value,
                    [
                        TransactionType::DEPOSIT->value,
                        TransactionType::PAYMENT->value,
                    ],
                    true
                )
            ) {
                throw new InvalidTransactionException(
                    'This transaction type cannot be refunded.'
                );
            }

            $wallet = $this->walletService->lock($walletId);

            $this->walletService->ensureActive($wallet);

            if ($wallet->currency !== $original->currency) {
                throw new InvalidTransactionException(
                    'Wallet currency does not match original transaction.'
                );
            }

            $walletAccount = Account::query()
                ->where('wallet_id', $wallet->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Prevent duplicate refunds by checking existing
             * refund transactions linked to the original reference.
             */
            $alreadyRefunded = Transaction::query()
                ->where('type', TransactionType::REFUND)
                ->whereJsonContains(
                    'metadata->original_transaction_id',
                    $original->id
                )
                ->exists();

            if ($alreadyRefunded) {
                throw new InvalidTransactionException(
                    'This transaction has already been refunded.'
                );
            }

            $transaction = $this->transactionService->createPending(
                type: TransactionType::REFUND->value,
                amount: $original->amount,
                currency: $original->currency->value,
                initiatedBy: $initiatedBy,
                description: $reason ?? 'Transaction refund',
                metadata: [
                    'original_transaction_id' => $original->id,
                    'original_reference' => $original->reference,
                ],
            );

            $this->transactionService->markProcessing(
                $transaction
            );

            $this->ledgerService->post(
                transaction: $transaction,
                debitAccount: $refundSourceAccount,
                creditAccount: $walletAccount,
                amount: $original->amount,
            );

            $this->walletService->increaseBalance(
                wallet: $wallet,
                amount: $original->amount,
            );

            $this->transactionService->markCompleted(
                $transaction
            );

            return $transaction->fresh();
        });
    }
}