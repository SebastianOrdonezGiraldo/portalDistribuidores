<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_branches', function (Blueprint $table) {
            // Null for branches created before the field existed; checkout asks for it once.
            $table->string('department', 120)->nullable()->after('city');
        });
    }

    public function down(): void
    {
        Schema::table('company_branches', function (Blueprint $table) {
            $table->dropColumn('department');
        });
    }
};
