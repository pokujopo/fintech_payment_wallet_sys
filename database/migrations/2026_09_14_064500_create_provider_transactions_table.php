<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transaction_id')
                ->constrained('transactions')
                ->restrictOnDelete();

            $table->string('provider', 50);

            $table->string('provider_reference', 128);

            $table->string('provider_transaction_id', 128)
                ->nullable();

            $table->string('provider_status', 50)
                ->nullable();

            $table->decimal('amount', 20, 4);

            $table->char('currency', 3);

            $table->json('metadata')
                ->nullable();

            $table->timestamps();

            $table->unique(
                ['provider', 'provider_reference'],
                'provider_reference_unique'
            );

            $table->index(
                'transaction_id',
                'provider_transaction_transaction_index'
            );

            $table->index(
                ['provider', 'provider_status'],
                'provider_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_transactions');
    }
};