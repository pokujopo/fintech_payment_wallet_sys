<?php

namespace App\Core\Transaction\Contracts;

use App\Models\Transaction;

interface TransactionContract
{
    public function createPending(
        string $type,
        string $amount,
        string $currency,
        ?int $initiatedBy = null,
        ?string $description = null,
        array $metadata = [],
    ): Transaction;

    public function markProcessing(
        Transaction $transaction,
    ): void;

    public function markCompleted(
        Transaction $transaction,
    ): void;

    public function markFailed(
        Transaction $transaction,
        ?string $reason = null,
    ): void;
}