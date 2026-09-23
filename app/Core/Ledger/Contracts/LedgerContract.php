<?php

namespace App\Core\Ledger\Contracts;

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