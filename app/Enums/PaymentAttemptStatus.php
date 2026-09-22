<?php

namespace App\Enums;

enum PaymentAttemptStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SUCCESSFUL = 'successful';
    case FAILED = 'failed';
    case TIMEOUT = 'timeout';
}