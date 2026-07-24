<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only. Never UPDATE or DELETE a row here. Every money movement
        // is exactly two rows: one debit, one credit, same transaction_id, net zero.
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('transaction_id')->index(); // groups the debit+credit pair
            $table->uuid('wallet_id');
            $table->foreign('wallet_id')->references('id')->on('wallets')->cascadeOnDelete();
            $table->enum('direction', ['debit', 'credit']);
            $table->bigInteger('amount_minor'); // always positive; direction gives sign
            $table->bigInteger('balance_after_minor'); // wallet balance snapshot after this entry
            $table->string('type'); // e.g. wallet_funding, transfer_out, transfer_in, bill_payment, reversal
            $table->string('reference')->unique(); // idempotency-safe external/internal reference
            $table->json('metadata')->nullable(); // e.g. counterparty, provider response
            $table->timestamp('created_at');

            $table->index(['wallet_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
