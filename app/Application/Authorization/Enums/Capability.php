<?php

namespace App\Application\Authorization\Enums;

enum Capability: string
{
    case DEPOSIT = 'wallet.deposit';
    case WITHDRAW = 'wallet.withdraw';
    case TRANSFER = 'wallet.transfer';

    case VIEW_WALLET = 'wallet.view';
    case VIEW_TRANSACTIONS = 'transactions.view';

    case ADMIN_USERS_VIEW = 'admin.users.view';
    case ADMIN_USERS_MANAGE = 'admin.users.manage';
    case ADMIN_TRANSACTIONS_VIEW = 'admin.transactions.view';
}