<?php

use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distributor_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distributor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('field', 20);
            $table->string('previous_value')->nullable();
            $table->string('new_value')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['distributor_id', 'id']);
        });

        // The last tier change was already known: with two tiers, the previous one is the other.
        DB::table('distributors')
            ->leftJoin('users', 'users.id', '=', 'distributors.tier_changed_by_id')
            ->whereNotNull('distributors.tier_changed_at')
            ->orderBy('distributors.tier_changed_at')
            ->get(['distributors.id', 'distributors.tier', 'distributors.tier_changed_at', 'users.id as user_id', 'users.name as user_name'])
            ->each(function (object $row): void {
                $tier = DistributorTier::from($row->tier);
                $previous = $tier === DistributorTier::Gold ? DistributorTier::Silver : DistributorTier::Gold;

                DB::table('distributor_changes')->insert([
                    'distributor_id' => $row->id,
                    'user_id' => $row->user_id,
                    'user_name' => $row->user_name,
                    'field' => 'tier',
                    'previous_value' => $previous->label(),
                    'new_value' => $tier->label(),
                    'created_at' => $row->tier_changed_at,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('distributor_changes');
    }
};
