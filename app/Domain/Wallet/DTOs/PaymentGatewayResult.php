<?php

namespace App\Domain\Wallet\DTOs;

final readonly class PaymentGatewayResult
{
    public function __construct(
        public bool $success,
        public string $status,
        public ?string $providerReference = null,
        public ?string $providerTransactionId = null,
        public ?string $message = null,
        public array $data = [],
    ) {
    }
}