<?php

namespace Tests\Feature\Authorization;

use App\Application\Authorization\Contracts\CapabilityPolicy;
use App\Application\Authorization\Enums\Capability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CapabilityPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_deposit(): void
    {
        $user = User::factory()->create();

        $policy = app(CapabilityPolicy::class);

        $this->assertTrue(
            $policy->allows($user, Capability::DEPOSIT)
        );
    }

    public function test_merchant_cannot_transfer(): void
    {
        $user = User::factory()
            ->merchant()
            ->create();

        $policy = app(CapabilityPolicy::class);

        $this->assertFalse(
            $policy->allows($user, Capability::TRANSFER)
        );
    }

    public function test_agent_can_transfer(): void
    {
        $user = User::factory()
            ->agent()
            ->create();

        $policy = app(CapabilityPolicy::class);

        $this->assertTrue(
            $policy->allows($user, Capability::TRANSFER)
        );
    }

    public function test_admin_cannot_perform_customer_transfer_by_default(): void
    {
        $user = User::factory()
            ->admin()
            ->create();

        $policy = app(CapabilityPolicy::class);

        $this->assertFalse(
            $policy->allows($user, Capability::TRANSFER)
        );
    }

    public function test_suspended_user_has_no_capabilities(): void
    {
        $user = User::factory()
            ->suspended()
            ->create();

        $policy = app(CapabilityPolicy::class);

        $this->assertFalse(
            $policy->allows($user, Capability::DEPOSIT)
        );
    }

    public function test_frozen_user_has_no_capabilities(): void
    {
        $user = User::factory()
            ->frozen()
            ->create();

        $policy = app(CapabilityPolicy::class);

        $this->assertFalse(
            $policy->allows($user, Capability::WITHDRAW)
        );
    }
}