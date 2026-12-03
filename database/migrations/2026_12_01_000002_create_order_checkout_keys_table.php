<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consumed checkout keys, kept after their order is deleted (order_id → NULL)
 * so a stale copy of an already ordered cart can never be ordered again.
 *
 * New table only: the previous release never reads or writes it, so a symlink
 * rollback keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_checkout_keys', function (Blueprint $table): void {
            $table->string('checkout_key', 64)->primary();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        DB::table('order_checkout_keys')->insertUsing(
            ['checkout_key', 'order_id', 'created_at'],
            DB::table('orders')
                ->whereNotNull('idempotency_key')
                ->select(['idempotency_key', 'id', 'created_at'])
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('order_checkout_keys');
    }
};
