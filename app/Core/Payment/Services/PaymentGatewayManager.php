<?php

namespace App\Core\Payment\Services;

use App\Core\Payment\Contracts\PaymentGatewayInterface;
use App\Core\Payment\Gateways\AzamPayGateway;
use App\Core\Payment\Gateways\ClickPesaGateway;
use App\Core\Payment\Gateways\SelcomGateway;
use App\Core\Payment\Gateways\MockPayGateway;
use RuntimeException;

final class PaymentGatewayManager
{
    public function resolve(string $provider): PaymentGatewayInterface
    {
        return match (strtolower($provider)) {
            'mockpay' => $this->mockPay(),
            'azampay' => $this->azampay(),
            'clickpesa' => $this->clickPesa(),
            'selcom' => $this->selcom(),
            //'mockpay' => $this->mockPay(),

            default => throw new RuntimeException(
                "Unsupported payment provider: {$provider}"
            ),
        };
    }

    private function mockPay(): PaymentGatewayInterface
{
    if (! config(
        'services.payments.providers.mockpay.enabled',
        false
    )) {
        throw new RuntimeException(
            'MockPay provider is disabled.'
        );
    }

    return app(MockPayGateway::class);
}

    private function azampay(): PaymentGatewayInterface
    {
        if (! config(
            'services.payments.providers.azampay.enabled',
            false
        )) {
            throw new RuntimeException(
                'AzamPay provider is disabled.'
            );
        }

        return app(AzamPayGateway::class);
    }

    private function clickPesa(): PaymentGatewayInterface
    {
        if (! config(
            'services.payments.providers.clickpesa.enabled',
            false
        )) {
            throw new RuntimeException(
                'ClickPesa provider is disabled.'
            );
        }

        return app(ClickPesaGateway::class);
    }

    private function selcom(): PaymentGatewayInterface
    {
        if (! config(
            'services.payments.providers.selcom.enabled',
            false
        )) {
            throw new RuntimeException(
                'Selcom provider is disabled.'
            );
        }

        return app(SelcomGateway::class);
    }
}