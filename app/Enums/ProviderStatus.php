<?php

namespace App\Enums;

enum ProviderStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SUCCESS = 'success';
    case FAILED = 'failed';
    case UNKNOWN = 'unknown';
}