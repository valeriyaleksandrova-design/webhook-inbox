<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            // Where accepted events are forwarded (Slack, Make, n8n, your own API...).
            $table->string('forward_url')->nullable();
            // Optional HMAC secret. When set, requests must carry a valid X-Signature header.
            $table->string('signing_secret')->nullable();
            // Header the sender may use to pass its own idempotency key.
            $table->string('idempotency_header')->default('Idempotency-Key');
            // Payload fields (dot notation) combined into a dedup key when the sender has no event id.
            $table->json('dedup_fields')->nullable();
            $table->unsignedTinyInteger('max_attempts')->default(4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('endpoints');
    }
};
