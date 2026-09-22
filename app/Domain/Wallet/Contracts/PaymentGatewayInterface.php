<?php

namespace App\Domain\Wallet\Contracts;

use App\Domain\Wallet\DTOs\DepositData;
use App\Domain\Wallet\DTOs\PaymentGatewayResult;
use App\Domain\Wallet\DTOs\WithdrawalData;
use App\Models\PaymentAttempt;
use App\Models\Transaction;

interface PaymentGatewayInterface
{
    public function collect(
        DepositData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult;

    public function payout(
        WithdrawalData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult;

    public function checkStatus(
        PaymentAttempt $attempt,
    ): PaymentGatewayResult;

    public function verifyWebhook(
        array $payload,
        ?string $signature = null,
    ): PaymentGatewayResult;
}