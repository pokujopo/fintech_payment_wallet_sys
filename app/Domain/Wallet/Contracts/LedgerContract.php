<?php

namespace App\Domain\Wallet\Contracts;

use App\Models\Account;
use App\Models\Transaction;

interface LedgerContract
{
    public function post(
        Transaction $transaction,
        Account $debitAccount,
        Account $creditAccount,
        string $amount
    ): void;
}