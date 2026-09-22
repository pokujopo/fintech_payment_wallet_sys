<?php

namespace App\Domain\Wallet\DTOs;

final readonly class WithdrawalData
{
    public function __construct(
        public int $walletId,
        public string $amount,
        public string $currency,
        public string $phoneNumber,
        public string $provider,
        public string $operator,
        public ?string $description = null,
        public array $metadata = [],
    ) {
    }
}