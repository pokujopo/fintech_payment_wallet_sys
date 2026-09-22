<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();

            $table->string('reference', 64)
                ->unique();

            $table->string('type', 30);

            $table->decimal('amount', 20, 4);

            $table->decimal('fee', 20, 4)
                ->default(0);

            $table->char('currency', 3);

            $table->string('status', 30)
                ->default('pending');

            $table->foreignId('initiated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('description', 500)
                ->nullable();

            $table->json('metadata')
                ->nullable();

            $table->timestamps();

            $table->index(
                ['status', 'created_at'],
                'transactions_status_created_index'
            );

            $table->index(
                ['type', 'created_at'],
                'transactions_type_created_index'
            );

            $table->index(
                ['initiated_by', 'created_at'],
                'transactions_initiator_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};