<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transaction_id')
                ->constrained('transactions')
                ->restrictOnDelete();

            $table->string('provider', 50);

            $table->unsignedInteger('attempt_number');

            $table->string('request_reference', 128)
                ->nullable();

            $table->string('provider_reference', 128)
                ->nullable();

            $table->string('status', 30)
                ->default('pending');

            $table->json('request_payload')
                ->nullable();

            $table->json('response_payload')
                ->nullable();

            $table->string('error_code', 100)
                ->nullable();

            $table->text('error_message')
                ->nullable();

            $table->timestamp('started_at')
                ->nullable();

            $table->timestamp('completed_at')
                ->nullable();

            $table->timestamps();

            $table->unique(
                ['transaction_id', 'attempt_number'],
                'payment_attempt_transaction_number_unique'
            );

            $table->index(
                ['provider', 'status'],
                'payment_attempt_provider_status_index'
            );

            $table->index(
                ['provider_reference', 'provider'],
                'payment_attempt_provider_reference_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};