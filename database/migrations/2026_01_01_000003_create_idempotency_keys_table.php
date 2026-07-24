<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every money-moving endpoint and every webhook handler checks this table
        // FIRST, before doing anything. Prevents double-processing on retries.
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->string('key')->primary(); // e.g. client-supplied UUID or provider's event id
            $table->string('scope'); // e.g. 'transfer', 'webhook:providus', 'bill_payment'
            $table->uuid('transaction_id')->nullable();
            $table->json('response_snapshot')->nullable(); // cached response to replay on retry
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
