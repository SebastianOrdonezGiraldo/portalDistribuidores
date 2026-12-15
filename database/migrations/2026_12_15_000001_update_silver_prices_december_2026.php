<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * December 2026 Silver (distributor list L03) price update requested by the
 * business. Only `silver_price` is touched; the Gold `price` stays as is.
 * Mynd is discontinued and gets hidden from the catalog.
 */
return new class extends Migration
{
    /** @var array<string, int> */
    public const SILVER_PRICES = [
        'BGM-01' => 998000,
        'CB-09' => 65000,
        'CDP-01' => 9000,
        'FA-01' => 9500,
        'FA-03' => 9500,
        'FA-04' => 9500,
        'FA-05' => 9500,
        'IMA-01' => 242000,
        'MN-03' => 34000,
        'MNA-01' => 49000,
        'PB-08' => 368907,
        'PGA-05' => 38000,
        'SG-01' => 39000,
        'T-01' => 122900,
        'T-02' => 138900,
        'T-07' => 239900,
        'T-17' => 450000,
        'TC-18' => 1850000,
        'UL-09' => 6170000,
    ];

    /** @var list<string> */
    public const DISCONTINUED_SKUS = [
        '5033435134359', // Mynd
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::SILVER_PRICES as $sku => $silverPrice) {
            DB::table('products')
                ->where('sku', $sku)
                ->update(['silver_price' => $silverPrice, 'updated_at' => $now]);
        }

        DB::table('products')
            ->whereIn('sku', self::DISCONTINUED_SKUS)
            ->update(['is_active' => false, 'updated_at' => $now]);
    }

    public function down(): void
    {
        // Data update: previous prices are not restored automatically.
    }
};
