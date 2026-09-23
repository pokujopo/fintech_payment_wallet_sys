<?php

namespace App\Core\Payment\Contracts;

use App\Core\Wallet\DTOs\DepositData;
use App\Core\Payment\DTOs\PaymentGatewayResult;
use App\Core\Wallet\DTOs\WithdrawalData;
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