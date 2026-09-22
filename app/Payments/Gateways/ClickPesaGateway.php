<?php

namespace App\Payments\Gateways;

use App\Domain\Wallet\Contracts\PaymentGatewayInterface;
use App\Domain\Wallet\DTOs\DepositData;
use App\Domain\Wallet\DTOs\PaymentGatewayResult;
use App\Domain\Wallet\DTOs\WithdrawalData;
use App\Domain\Wallet\Exceptions\PaymentGatewayException;
use App\Models\PaymentAttempt;
use App\Models\Transaction;

class ClickPesaGateway implements PaymentGatewayInterface
{
    public function collect(
        DepositData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'ClickPesa provider is not enabled.'
        );
    }

    public function payout(
        WithdrawalData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'ClickPesa provider is not enabled.'
        );
    }

    public function checkStatus(
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'ClickPesa provider is not enabled.'
        );
    }

    public function verifyWebhook(
        array $payload,
        ?string $signature = null,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'ClickPesa provider is not enabled.'
        );
    }
}