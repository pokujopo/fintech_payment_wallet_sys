<?php

namespace App\Application\Authorization\Policies;

use App\Application\Authorization\Context\WalletAuthorizationContext;
use App\Application\Authorization\Exceptions\ResourceAccessDeniedException;
use App\Enums\UserStatus;
use App\Enums\WalletStatus;
use App\Models\User;

final class WalletAccessPolicy
{
    public function allows(
        User $user,
        WalletAuthorizationContext $context,
    ): bool {
        $wallet = $context->wallet();

        if ($user->status !== UserStatus::ACTIVE) {
            return false;
        }

        if ($wallet->status !== WalletStatus::ACTIVE) {
            return false;
        }

        return (int) $wallet->user_id === (int) $user->id;
    }

    public function authorize(
        User $user,
        WalletAuthorizationContext $context,
    ): void {
        if (! $this->allows($user, $context)) {
            throw new ResourceAccessDeniedException();
        }
    }
}