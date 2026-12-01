<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency key per checkout submission.
 *
 * Additive and nullable so the previous release (which never writes it) keeps
 * working after a symlink rollback: NULLs never collide on a UNIQUE index in
 * PostgreSQL or SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('idempotency_key', 64)->nullable()->after('oc_number');
            $table->unique('idempotency_key', 'orders_idempotency_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_idempotency_key_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
