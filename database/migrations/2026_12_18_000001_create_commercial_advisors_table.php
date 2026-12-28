<?php

use App\Modules\Orders\Support\AdvisorWhatsappNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Advisors stop depending on the distributor tier and are assigned per company.
 *
 * commerce_tier_advisors is kept, unused, as the record of the previous assignment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_advisors', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 120);
            $table->string('whatsapp', 30)->unique();
            $table->string('whatsapp_phone_number_id', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('distributors', function (Blueprint $table): void {
            $table->foreignId('commercial_advisor_id')
                ->nullable()
                ->constrained('commercial_advisors')
                ->restrictOnDelete();
        });

        $this->assignCurrentAdvisors();
    }

    public function down(): void
    {
        Schema::table('distributors', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('commercial_advisor_id');
        });

        Schema::dropIfExists('commercial_advisors');
    }

    /** Every company starts with the advisor its tier had until today. */
    private function assignCurrentAdvisors(): void
    {
        foreach (DB::table('commerce_tier_advisors')->orderBy('id')->get() as $row) {
            $whatsapp = AdvisorWhatsappNormalizer::normalize($row->advisor_whatsapp) ?? (string) $row->advisor_whatsapp;

            $advisorId = DB::table('commercial_advisors')->where('whatsapp', $whatsapp)->value('id')
                ?? DB::table('commercial_advisors')->insertGetId([
                    'name' => $row->advisor_name,
                    'email' => $row->advisor_email,
                    'whatsapp' => $whatsapp,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('distributors')
                ->where('tier', $row->tier)
                ->whereNull('commercial_advisor_id')
                ->update(['commercial_advisor_id' => $advisorId]);
        }
    }
};
