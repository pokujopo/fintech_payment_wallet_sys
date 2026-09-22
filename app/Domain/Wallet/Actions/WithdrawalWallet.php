<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Contracts\LedgerContract;
use App\Domain\Wallet\Contracts\WalletContract;
use App\Domain\Wallet\DTOs\WithdrawalData;
use App\Domain\Wallet\Services\TransactionService;
use App\Enums\AccountType;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class WithdrawalWallet
{
    public function __construct(
        private readonly WalletContract $walletService,
        private readonly LedgerContract $ledgerService,
        private readonly TransactionService $transactionService,
    ) {
    }

    public function execute(
        WithdrawalData $data,
        ?int $initiatedBy = null,
    ): Transaction {
        return DB::transaction(function () use (
            $data,
            $initiatedBy,
        ) {
            /*
             * Lock wallet first.
             *
             * This prevents concurrent withdrawals from
             * spending the same available balance.
             */
            $wallet = $this->walletService->lock(
                $data->walletId
            );

            $this->walletService->ensureActive($wallet);

            /*
             * Currency must match wallet currency.
             */
            if ($wallet->currency->value !== $data->currency) {
                throw new InvalidArgumentException(
                    'Wallet currency does not match withdrawal currency.'
                );
            }

            /*
             * Validate available balance while wallet is locked.
             */
            $this->walletService->ensureSufficientBalance(
                $wallet,
                $data->amount,
            );

            /*
             * User wallet accounting account.
             */
            $walletAccount = Account::query()
                ->where('wallet_id', $wallet->id)
                ->where('currency', $data->currency)
                ->lockForUpdate()
                ->first();

            if (! $walletAccount) {
                throw new InvalidArgumentException(
                    'Wallet accounting account not found.'
                );
            }

            /*
             * Central withdrawal pending liability account.
             *
             * Example:
             *
             * WITHDRAWAL_PENDING_TZS
             */
            $pendingAccount = Account::query()
                ->where(
                    'code',
                    'WITHDRAWAL_PENDING_' . $data->currency
                )
                ->where(
                    'type',
                    AccountType::LIABILITY
                )
                ->where(
                    'currency',
                    $data->currency
                )
                ->lockForUpdate()
                ->first();

            if (! $pendingAccount) {
                throw new InvalidArgumentException(
                    'Withdrawal pending account not found.'
                );
            }

            /*
             * Create transaction.
             *
             * It is NOT completed here.
             *
             * Provider payout is still pending.
             */
            $transaction = $this->transactionService->createPending(
                type: TransactionType::WITHDRAWAL->value,
                amount: $data->amount,
                currency: $data->currency,
                initiatedBy: $initiatedBy,
                description:
                    $data->description
                    ?? 'Wallet withdrawal',
                metadata: array_merge(
                    $data->metadata,
                    [
                        'wallet_id' => $wallet->id,
                        'wallet_account_id' => $walletAccount->id,
                        'pending_account_id' => $pendingAccount->id,
                        'provider' => $data->provider,
                        'operator' => $data->operator,
                        'phone_number' => $data->phoneNumber,
                        'flow' => 'wallet_withdrawal',
                    ],
                ),
            );

            /*
             * Reserve the user's funds.
             *
             * DR USER WALLET
             * CR WITHDRAWAL PENDING
             */
            $this->ledgerService->post(
                transaction: $transaction,
                debitAccount: $walletAccount,
                creditAccount: $pendingAccount,
                amount: $data->amount,
            );

            /*
             * Remove reserved amount from available wallet balance.
             *
             * This happens BEFORE provider payout so that
             * concurrent withdrawal requests cannot overspend.
             */
            $this->walletService->decreaseBalance(
                wallet: $wallet,
                amount: $data->amount,
            );

            /*
             * Transaction remains processing until provider
             * confirms the payout.
             */
            $this->transactionService->markProcessing(
                $transaction
            );

            return $transaction->fresh();
        });
    }
}