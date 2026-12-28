<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->boolean('by_email')->default(false);
            $table->string('whatsapp_phone', 20)->nullable();
            $table->timestamp('whatsapp_consented_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->string('email_status', 20)->nullable();
            $table->string('whatsapp_status', 20)->nullable();
            $table->string('whatsapp_message_id', 191)->nullable();
            $table->string('whatsapp_error', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'product_id']);
        });

        // One open alert per user and item; closed ones stay as history.
        DB::statement("CREATE UNIQUE INDEX stock_alerts_one_pending ON stock_alerts (user_id, product_id, COALESCE(product_variant_id, 0)) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
    }
};
