<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();

            $table->string('name');

            $table->string('code', 64)
                ->unique();

            $table->string('type', 30);

            $table->char('currency', 3);

            $table->string('status', 20)
                ->default('active');

            $table->foreignId('wallet_id')
                ->nullable()
                ->unique()
                ->constrained('wallets')
                ->restrictOnDelete();

            $table->json('metadata')
                ->nullable();

            $table->timestamps();

            $table->index(
                ['type', 'status'],
                'accounts_type_status_index'
            );

            $table->index(
                ['currency', 'status'],
                'accounts_currency_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};