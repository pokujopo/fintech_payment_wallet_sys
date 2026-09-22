<?php

namespace App\Console\Commands;

use App\Domain\Wallet\Services\AccountService;
use App\Enums\Currency;
use Illuminate\Console\Command;

final class ProvisionPaymentAccounts extends Command
{
    protected $signature = 'wallet:provision-accounts';

    protected $description = 'Provision system accounting accounts required by the wallet system';

    public function __construct(
        private readonly AccountService $accountService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $accounts = [
            ['provider' => 'azampay', 'currency' => Currency::TZS],
        ];

        foreach ($accounts as $account) {
            $created = $this->accountService->providerClearingAccount(
                provider: $account['provider'],
                currency: $account['currency'],
            );

            $this->info(
                "Ready: {$created->code}"
            );
        }

        return self::SUCCESS;
    }
}
