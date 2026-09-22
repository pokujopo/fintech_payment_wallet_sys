<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Contracts\TransactionContract;
use App\Domain\Wallet\Contracts\WalletContract;
use App\Domain\Wallet\DTOs\DepositData;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class DepositWallet
{
    public function __construct(
        private readonly WalletContract $walletService,
        private readonly TransactionContract $transactionService,
    ) {
    }

    public function handle(
        int $walletId,
        DepositData $data,
    ): Transaction {
        return DB::transaction(function () use (
            $walletId,
            $data,
        ) {
            $wallet = $this->walletService->lock($walletId);

            $this->walletService->ensureActive($wallet);

            if ($wallet->currency->value !== $data->currency) {
                throw new InvalidArgumentException('Wallet currency does not match deposit currency.');
            }

            if (! preg_match(
                '/^\d+(\.\d{1,4})?$/',
                $data->amount
            )) {
                throw new InvalidArgumentException(
                    'Invalid deposit amount.'
                );
            }

            if (bccomp($data->amount, '0', 4) <= 0) {
                throw new InvalidArgumentException(
                    'Deposit amount must be greater than zero.'
                );
            }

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

            return $this->transactionService->createPending(
                type: 'deposit',
                amount: $data->amount,
                currency: $data->currency,
                initiatedBy: $wallet->user_id,
                description: 'Wallet deposit',
                metadata: [
                    'wallet_id' => $wallet->id,
                    'wallet_account_id' => $walletAccount->id,
                    'provider' => $data->provider,
                    'operator' => $data->operator,
                    'phone_number' => $data->phoneNumber,
                    'flow' => 'wallet_deposit',
                ],
            );
        });
    }
}