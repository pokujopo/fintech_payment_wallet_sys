<?php

namespace Tests\Feature\Authorization;

use App\Application\Authorization\Context\WalletAuthorizationContext;
use App\Application\Authorization\Policies\WalletAccessPolicy;
use App\Enums\Currency;
use App\Enums\WalletStatus;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletAccessPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_access_owned_wallet(): void
    {
        $user = User::factory()->create();

        $wallet = Wallet::query()->create([
            'user_id' => $user->id,
            'currency' => Currency::TZS,
            'balance' => '0.0000',
            'status' => WalletStatus::ACTIVE,
        ]);

        $policy = app(WalletAccessPolicy::class);

        $this->assertTrue(
            $policy->allows(
                $user,
                new WalletAuthorizationContext($wallet),
            )
        );
    }

    public function test_user_cannot_access_another_users_wallet(): void
    {
        $owner = User::factory()->create();

        $attacker = User::factory()->create();

        $wallet = Wallet::query()->create([
            'user_id' => $owner->id,
            'currency' => Currency::TZS,
            'balance' => '0.0000',
            'status' => WalletStatus::ACTIVE,
        ]);

        $policy = app(WalletAccessPolicy::class);

        $this->assertFalse(
            $policy->allows(
                $attacker,
                new WalletAuthorizationContext($wallet),
            )
        );
    }

    public function test_inactive_user_cannot_access_wallet(): void
    {
        $user = User::factory()
            ->suspended()
            ->create();

        $wallet = Wallet::query()->create([
            'user_id' => $user->id,
            'currency' => Currency::TZS,
            'balance' => '0.0000',
            'status' => WalletStatus::ACTIVE,
        ]);

        $policy = app(WalletAccessPolicy::class);

        $this->assertFalse(
            $policy->allows(
                $user,
                new WalletAuthorizationContext($wallet),
            )
        );
    }

    public function test_user_cannot_access_inactive_wallet(): void
    {
        $user = User::factory()->create();

        $wallet = Wallet::query()->create([
            'user_id' => $user->id,
            'currency' => Currency::TZS,
            'balance' => '0.0000',
            'status' => WalletStatus::FROZEN,
        ]);

        $policy = app(WalletAccessPolicy::class);

        $this->assertFalse(
            $policy->allows(
                $user,
                new WalletAuthorizationContext($wallet),
            )
        );
    }
}