<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('tier')->default('tier_0')->after('email');
            $table->string('nin')->nullable()->after('tier');
            $table->string('kyc_status')->default('pending')->after('nin');
            $table->string('phone')->nullable()->after('kyc_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['tier', 'nin', 'kyc_status', 'phone']);
        });
    }
};
