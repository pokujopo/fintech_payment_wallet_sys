<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->char('currency', 3);

            $table->decimal('balance', 20, 4)
                ->default(0);

            $table->string('status')
                ->default('active');

            $table->timestamps();

            $table->unique(
                ['user_id', 'currency'],
                'wallets_user_currency_unique'
            );

            $table->index(
                ['user_id', 'status'],
                'wallets_user_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};