<?php

namespace App\Application\Authorization\Policies;

use App\Application\Authorization\Contracts\CapabilityPolicy;
use App\Application\Authorization\Enums\Capability;
use App\Application\Authorization\Exceptions\CapabilityDeniedException;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

final class RoleCapabilityPolicy implements CapabilityPolicy
{
    public function allows(
        User $user,
        Capability $capability,
    ): bool {
        if ($user->status !== UserStatus::ACTIVE) {
            return false;
        }

        $role = $user->role->value;

        $capabilities = config(
            "authorization.roles.{$role}",
            []
        );

        return in_array(
            $capability->value,
            $capabilities,
            true,
        );
    }

    public function authorize(
        User $user,
        Capability $capability,
    ): void {
        if (! $this->allows($user, $capability)) {
            throw new CapabilityDeniedException();
        }
    }
}