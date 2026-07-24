<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only. Separate from business tables on purpose — never joined
        // into normal queries, never mutated, kept for compliance/forensics.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type')->default('user'); // user, admin, system, webhook
            $table->string('action'); // e.g. 'wallet.transfer', 'auth.login', 'kyc.approved'
            $table->string('ip_address')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
