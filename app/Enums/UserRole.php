<?php

namespace App\Enums;

enum UserRole: string
{
    case CUSTOMER = 'customer';
    case AGENT = 'agent';
    case MERCHANT = 'merchant';
    case ADMIN = 'admin';
}