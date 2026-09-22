<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();

            $table->string('provider', 50);

            $table->string('event_id', 128);

            $table->string('event_type', 100)
                ->nullable();

            $table->text('signature')
                ->nullable();

            $table->json('payload');

            $table->string('status', 30)
                ->default('pending');

            $table->timestamp('processed_at')
                ->nullable();

            $table->text('error_message')
                ->nullable();

            $table->timestamps();

            $table->unique(
                ['provider', 'event_id'],
                'webhook_provider_event_unique'
            );

            $table->index(
                ['provider', 'status'],
                'webhook_provider_status_index'
            );

            $table->index(
                'created_at',
                'webhook_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};