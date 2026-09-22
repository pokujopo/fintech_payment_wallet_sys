<?php

namespace App\Domain\Wallet\DTOs;

final readonly class DepositData
{
    public function __construct(
        public string $amount,
        public string $currency,
        public string $phoneNumber,
        public string $provider,
        public string $operator,

    ) {
    }
}