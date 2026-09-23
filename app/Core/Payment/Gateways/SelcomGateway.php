<?php

namespace App\Core\Payment\Gateways;

use App\Core\Payment\Contracts\PaymentGatewayInterface;
use App\Core\Wallet\DTOs\DepositData;
use App\Core\Payment\DTOs\PaymentGatewayResult;
use App\Core\Wallet\DTOs\WithdrawalData;
use App\Core\Payment\Exceptions\PaymentGatewayException;
use App\Models\PaymentAttempt;
use App\Models\Transaction;

class SelcomGateway implements PaymentGatewayInterface
{
    public function collect(
        DepositData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'Selcom provider is not enabled.'
        );
    }

    public function payout(
        WithdrawalData $data,
        Transaction $transaction,
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'Selcom provider is not enabled.'
        );
    }

    public function checkStatus(
        PaymentAttempt $attempt,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'Selcom provider is not enabled.'
        );
    }

    public function verifyWebhook(
        array $payload,
        ?string $signature = null,
    ): PaymentGatewayResult {
        throw new PaymentGatewayException(
            'Selcom provider is not enabled.'
        );
    }
}