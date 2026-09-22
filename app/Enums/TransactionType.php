<?php

namespace App\Enums;

enum TransactionType: string
{
    case DEPOSIT = 'deposit';
    case WITHDRAWAL = 'withdrawal';
    case TRANSFER = 'transfer';
    case PAYMENT = 'payment';
    case REFUND = 'refund';
    case REVERSAL = 'reversal';
    case ADJUSTMENT = 'adjustment';
}