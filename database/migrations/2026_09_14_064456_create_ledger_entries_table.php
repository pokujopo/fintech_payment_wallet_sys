<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transaction_id')
                ->constrained('transactions')
                ->restrictOnDelete();

            $table->foreignId('account_id')
                ->constrained('accounts')
                ->restrictOnDelete();

            $table->string('direction', 10);

            $table->decimal('amount', 20, 4);

            $table->char('currency', 3);

            $table->timestamps();

            $table->index(
                ['transaction_id', 'direction'],
                'ledger_transaction_direction_index'
            );

            $table->index(
                ['account_id', 'created_at'],
                'ledger_account_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};