<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tier_texts', function (Blueprint $table) {
            $table->id();
            $table->string('tier', 20)->unique();
            $table->string('price_label', 40);
            $table->string('price_note', 80)->nullable();
            $table->string('benefits_intro', 300)->nullable();
            $table->json('benefits');
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tier_texts');
    }
};
