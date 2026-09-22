<?php

namespace App\Domain\Wallet\Services;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\Currency;
use App\Models\Account;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

final class AccountService
{
    /**
     * Create or return the accounting account belonging to a wallet.
     */
    public function walletAccount(Wallet $wallet): Account
    {
        return DB::transaction(function () use ($wallet) {
            $account = Account::query()
                ->where('wallet_id', $wallet->id)
                ->lockForUpdate()
                ->first();

            if ($account) {
                return $account;
            }

            $currency = $wallet->currency->value;

            return Account::create([
                'name' => 'Wallet #' . $wallet->id,
                'code' => 'WALLET_' . $wallet->id . '_' . $currency,
                'type' => AccountType::LIABILITY,
                'currency' => $wallet->currency,
                'status' => AccountStatus::ACTIVE,
                'wallet_id' => $wallet->id,
                'metadata' => [
                    'account_role' => 'customer_wallet',
                ],
            ]);
        });
    }

    /**
     * Create or return a provider clearing account.
     */
    public function providerClearingAccount(
        string $provider,
        Currency $currency,
    ): Account {
        $provider = strtoupper(trim($provider));
        $currencyCode = $currency->value;

        return Account::query()->firstOrCreate(
            [
                'code' => $provider . '_CLEARING_' . $currencyCode,
            ],
            [
                'name' => $provider . ' Clearing - ' . $currencyCode,
                'type' => AccountType::CLEARING,
                'currency' => $currency,
                'status' => AccountStatus::ACTIVE,
                'wallet_id' => null,
                'metadata' => [
                    'account_role' => 'provider_clearing',
                    'provider' => strtolower($provider),
                ],
            ],
        );
    }
}