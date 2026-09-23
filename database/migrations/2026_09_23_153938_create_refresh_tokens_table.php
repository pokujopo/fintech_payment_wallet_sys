<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('token_hash', 64)->unique();

            $table->uuid('family_id')->index();

            $table->timestamp('expires_at')->index();

            $table->timestamp('revoked_at')->nullable()->index();

            $table->foreignId('replaced_by')
                ->nullable()
                ->constrained('refresh_tokens')
                ->nullOnDelete();

            $table->timestamp('last_used_at')->nullable();

            $table->timestamps();

            $table->index(
                ['user_id', 'family_id'],
                'refresh_tokens_user_family_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};