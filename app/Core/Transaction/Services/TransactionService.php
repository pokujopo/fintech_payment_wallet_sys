<?php

namespace App\Core\Transaction\Services;

use App\Core\Transaction\Contracts\TransactionContract;
use App\Enums\Currency;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use Illuminate\Support\Str;

class TransactionService implements TransactionContract
{
    public function createPending(
        string $type,
        string $amount,
        string $currency,
        ?int $initiatedBy = null,
        ?string $description = null,
        array $metadata = [],
    ): Transaction {
        return Transaction::query()->create([
            'reference' => $this->generateReference(),
            'type' => $type,
            'amount' => $amount,
            'fee' => '0.0000',
            'currency' => $currency,
            'status' => TransactionStatus::PENDING,
            'initiated_by' => $initiatedBy,
            'description' => $description,
            'metadata' => $metadata,
        ]);
    }

    public function markProcessing(
        Transaction $transaction,
    ): void {
        $transaction->update([
            'status' => TransactionStatus::PROCESSING,
        ]);
    }

    public function markCompleted(
        Transaction $transaction,
    ): void {
        $transaction->update([
            'status' => TransactionStatus::COMPLETED,
        ]);
    }

    public function markFailed(
        Transaction $transaction,
        ?string $reason = null,
    ): void {
        $metadata = $transaction->metadata ?? [];

        if ($reason !== null) {
            $metadata['failure_reason'] = $reason;
        }

        $transaction->update([
            'status' => TransactionStatus::FAILED,
            'metadata' => $metadata,
        ]);
    }

    private function generateReference(): string
    {
        do {
            $reference = 'TXN-' . now()->format('YmdHis') . '-' . strtoupper(
                Str::random(10)
            );
        } while (
            Transaction::query()
                ->where('reference', $reference)
                ->exists()
        );

        return $reference;
    }
}