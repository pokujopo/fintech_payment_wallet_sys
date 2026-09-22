<?php

namespace App\Models;

use App\Enums\PaymentAttemptStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    protected $fillable = [
        'transaction_id',
        'provider',
        'attempt_number',
        'request_reference',
        'provider_reference',
        'status',
        'request',
        'response',
        'error_code',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'status' => PaymentAttemptStatus::class,
        'request' => 'array',
        'response' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}