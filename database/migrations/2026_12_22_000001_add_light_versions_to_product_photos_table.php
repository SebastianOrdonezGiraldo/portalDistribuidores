<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_photos', function (Blueprint $table): void {
            $table->string('small_path')->nullable();
            $table->string('large_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_photos', function (Blueprint $table): void {
            $table->dropColumn(['small_path', 'large_path']);
        });
    }
};
