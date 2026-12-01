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
            $table->foreignId('endpoint_id')->constrained()->cascadeOnDelete();
            $table->string('dedup_key', 64);
            // header | fields | body_hash: how the dedup key was derived.
            $table->string('dedup_source', 16);
            $table->json('headers');
            $table->json('payload')->nullable();
            $table->longText('raw_body');
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->timestamp('last_duplicate_at')->nullable();
            // pending | delivered | failed | skipped (no forward_url)
            $table->string('status', 16)->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            // The database itself guarantees one event per key, even under concurrent retries.
            $table->unique(['endpoint_id', 'dedup_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
