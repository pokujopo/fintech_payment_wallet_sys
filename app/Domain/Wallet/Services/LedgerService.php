<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Wallet\Contracts\LedgerContract;
use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\Transaction;
use InvalidArgumentException;

final class LedgerService implements LedgerContract
{
    public function post(
        Transaction $transaction,
        Account $debitAccount,
        Account $creditAccount,
        string $amount,
    ): void {
        /*
         * Amount must always be positive.
         */
        if (
            ! preg_match(
                '/^\d+(\.\d{1,4})?$/',
                $amount
            )
        ) {
            throw new InvalidArgumentException(
                'Invalid ledger amount.'
            );
        }

        if (
            bccomp($amount, '0', 4) <= 0
        ) {
            throw new InvalidArgumentException(
                'Ledger amount must be greater than zero.'
            );
        }

        /*
         * Same account cannot debit and credit itself.
         */
        if (
            $debitAccount->id
            === $creditAccount->id
        ) {
            throw new InvalidArgumentException(
                'Debit and credit accounts must be different.'
            );
        }

        /*
         * Currency must match transaction.
         */
        if (
            $debitAccount->currency
            !== $transaction->currency
            ||
            $creditAccount->currency
            !== $transaction->currency
        ) {
            throw new InvalidArgumentException(
                'Ledger account currency does not match transaction currency.'
            );
        }

        /*
         * Debit entry.
         */
        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $debitAccount->id,
            'direction' => 'debit',
            'amount' => $amount,
            'currency' => $transaction->currency,
        ]);

        /*
         * Credit entry.
         */
        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $creditAccount->id,
            'direction' => 'credit',
            'amount' => $amount,
            'currency' => $transaction->currency,
        ]);
    }
}