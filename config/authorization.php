<?php

use App\Application\Authorization\Enums\Capability;

return [

    'roles' => [

        'customer' => [
            Capability::DEPOSIT->value,
            Capability::WITHDRAW->value,
            Capability::TRANSFER->value,
            Capability::VIEW_WALLET->value,
            Capability::VIEW_TRANSACTIONS->value,
        ],

        'merchant' => [
            Capability::DEPOSIT->value,
            Capability::WITHDRAW->value,
            Capability::VIEW_WALLET->value,
            Capability::VIEW_TRANSACTIONS->value,
        ],

        'agent' => [
            Capability::DEPOSIT->value,
            Capability::WITHDRAW->value,
            Capability::TRANSFER->value,
            Capability::VIEW_WALLET->value,
            Capability::VIEW_TRANSACTIONS->value,
        ],

        'admin' => [
            Capability::VIEW_WALLET->value,
            Capability::VIEW_TRANSACTIONS->value,
            Capability::ADMIN_USERS_VIEW->value,
            Capability::ADMIN_USERS_MANAGE->value,
            Capability::ADMIN_TRANSACTIONS_VIEW->value,
        ],
    ],

];