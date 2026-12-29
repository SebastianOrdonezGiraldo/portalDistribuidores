<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contapyme_sync_runs', function (Blueprint $table): void {
            $table->index('created_at');
            $table->index(['status', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::table('contapyme_sync_runs', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['status', 'finished_at']);
        });
    }
};
