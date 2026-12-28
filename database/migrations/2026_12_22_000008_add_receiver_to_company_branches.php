<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_branches', function (Blueprint $table) {
            // Null means the company's own contact receives there.
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_branches', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'phone']);
        });
    }
};
