<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Existing quotes keep both columns null, so they never expire on their own:
 * `quotes:old` lists them and releases only the ones the team chooses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('quote_expires_at')->nullable()->index();
            $table->timestamp('quote_expired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['quote_expires_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['quote_expires_at', 'quote_expired_at']);
        });
    }
};
