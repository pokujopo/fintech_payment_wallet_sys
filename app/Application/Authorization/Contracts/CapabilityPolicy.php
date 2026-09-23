<?php

namespace App\Application\Authorization\Contracts;

use App\Application\Authorization\Enums\Capability;
use App\Models\User;

interface CapabilityPolicy
{
    public function allows(
        User $user,
        Capability $capability,
    ): bool;

    public function authorize(
        User $user,
        Capability $capability,
    ): void;
}