<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Contracts\LedgerContract;
use App\Domain\Wallet\Contracts\WalletContract;
use App\Domain\Wallet\DTOs\TransferData;
use App\Domain\Wallet\Services\AccountService;
use App\Domain\Wallet\Services\TransactionService;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class TransferMoney
{
    public function __construct(
        private readonly WalletContract $walletService,
        private readonly LedgerContract $ledgerService,
        private readonly AccountService $accountService,
        private readonly TransactionService $transactionService,
    ) {
    }

    public function execute(
        TransferData $data,
        int $senderWalletId,
        ?int $initiatedBy = null,
    ): Transaction {
        /*
         * A wallet cannot transfer to itself.
         */
        if (
            $senderWalletId === $data->receiverWalletId
        ) {
            throw new RuntimeException(
                'Sender and receiver wallets must be different.'
            );
        }

        return DB::transaction(function () use (
            $data,
            $senderWalletId,
            $initiatedBy,
        ) {
            /*
             * Lock both wallets using deterministic ID order.
             *
             * This is important for concurrent transfers:
             *
             * Transfer A: wallet 1 -> wallet 2
             * Transfer B: wallet 2 -> wallet 1
             *
             * Both transactions acquire locks in the same
             * database order, preventing lock-order deadlocks.
             */
            $wallets = Wallet::query()
                ->whereIn('id', [
                    $senderWalletId,
                    $data->receiverWalletId,
                ])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /*
             * Validate sender wallet.
             */
            if (
                ! $wallets->has($senderWalletId)
            ) {
                throw new RuntimeException(
                    'Sender wallet not found.'
                );
            }

            /*
             * Validate receiver wallet.
             */
            if (
                ! $wallets->has(
                    $data->receiverWalletId
                )
            ) {
                throw new RuntimeException(
                    'Receiver wallet not found.'
                );
            }

            $sender = $wallets->get(
                $senderWalletId
            );

            $receiver = $wallets->get(
                $data->receiverWalletId
            );

            /*
             * Authorization.
             *
             * The authenticated user must own the sender wallet.
             */
            if (
                $initiatedBy !== null
                && (int) $sender->user_id !== $initiatedBy
            ) {
                throw new RuntimeException(
                    'You are not authorized to transfer from this wallet.'
                );
            }

            /*
             * Both wallets must be active.
             */
            $this->walletService->ensureActive(
                $sender
            );

            $this->walletService->ensureActive(
                $receiver
            );

            /*
             * Sender and receiver must use the same currency.
             */
            if (
                $sender->currency !== $receiver->currency
            ) {
                throw new RuntimeException(
                    'Sender and receiver wallets must use the same currency.'
                );
            }

            /*
             * Requested currency must match wallet currency.
             */
            if (
                strtoupper(trim($data->currency))
                !== $sender->currency->value
            ) {
                throw new RuntimeException(
                    'Transfer currency does not match wallet currency.'
                );
            }

            /*
             * Validate amount and prevent overdraft.
             *
             * Sender wallet is already locked.
             */
            $this->walletService->ensureSufficientBalance(
                $sender,
                $data->amount,
            );

            /*
             * Get the double-entry ledger accounts.
             *
             * Sender:
             * WALLET_X_TZS
             *
             * Receiver:
             * WALLET_Y_TZS
             */
            $senderAccount =
                $this->accountService->walletAccount(
                    $sender
                );

            $receiverAccount =
                $this->accountService->walletAccount(
                    $receiver
                );

            /*
             * Create the transaction as PENDING first.
             *
             * It remains inside the same DB transaction.
             *
             * If ledger posting or balance update fails,
             * this transaction is rolled back too.
             */
            $transaction =
                $this->transactionService->createPending(
                    type: TransactionType::TRANSFER->value,
                    amount: $data->amount,
                    currency: $sender->currency->value,
                    initiatedBy: $initiatedBy,
                    description: $data->description,
                    metadata: array_merge(
                        $data->metadata,
                        [
                            'flow' => 'wallet_transfer',
                            'sender_wallet_id' =>
                                $sender->id,
                            'receiver_wallet_id' =>
                                $receiver->id,
                        ],
                    ),
                );

            /*
             * DOUBLE-ENTRY ACCOUNTING
             *
             * DR SENDER WALLET
             * CR RECEIVER WALLET
             */
            $this->ledgerService->post(
                transaction: $transaction,
                debitAccount: $senderAccount,
                creditAccount: $receiverAccount,
                amount: $data->amount,
            );

            /*
             * Update denormalized wallet balances.
             *
             * Sender:
             * balance -= amount
             *
             * Receiver:
             * balance += amount
             */
            $this->walletService->decreaseBalance(
                $sender,
                $data->amount,
            );

            $this->walletService->increaseBalance(
                $receiver,
                $data->amount,
            );

            /*
             * Internal transfer has no provider and no webhook.
             *
             * Everything has succeeded inside the same DB
             * transaction, so mark it COMPLETED.
             */
            $this->transactionService->markCompleted(
                $transaction
            );

            return $transaction->fresh();
        });
    }
}