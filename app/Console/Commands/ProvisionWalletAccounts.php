<?php

namespace App\Console\Commands;

use App\Domain\Wallet\Services\AccountService;
use App\Models\Wallet;
use Illuminate\Console\Command;

final class ProvisionWalletAccounts extends Command
{
    protected $signature = 'wallet:provision-wallet-accounts';

    protected $description = 'Provision accounting accounts for all existing wallets';

    public function __construct(
        private readonly AccountService $accountService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $wallets = Wallet::query()
            ->orderBy('id')
            ->get();

        if ($wallets->isEmpty()) {
            $this->info('No wallets found.');
            return self::SUCCESS;
        }

        foreach ($wallets as $wallet) {
            $account = $this->accountService->walletAccount($wallet);

            $this->info(
                "Ready: Wallet #{$wallet->id} → {$account->code}"
            );
        }

        $this->newLine();
        $this->info("Provisioned {$wallets->count()} wallet account(s).");

        return self::SUCCESS;
    }
}