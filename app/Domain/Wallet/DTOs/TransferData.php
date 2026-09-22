<?php

namespace App\Domain\Wallet\DTOs;

final readonly class TransferData
{
    public function __construct(
        public int $receiverWalletId,
        public string $amount,
        public string $currency,
        public ?string $description = null,
        public array $metadata = [],
    ) {
    }
}