<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('key', 128);

            $table->string('endpoint', 255);

            $table->string('request_hash', 64);

            $table->foreignId('transaction_id')
                ->nullable()
                ->constrained('transactions')
                ->nullOnDelete();

            $table->unsignedSmallInteger('response_code')
                ->nullable();

            $table->json('response_body')
                ->nullable();

            $table->timestamp('expires_at');

            $table->timestamps();

            $table->unique(
                ['user_id', 'key'],
                'idempotency_user_key_unique'
            );

            $table->index(
                'expires_at',
                'idempotency_expires_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};