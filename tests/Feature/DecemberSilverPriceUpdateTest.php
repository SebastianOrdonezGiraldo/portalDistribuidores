<?php

namespace Tests\Feature;

use App\Modules\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DecemberSilverPriceUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_updates_only_silver_prices_and_hides_mynd(): void
    {
        $tens = Product::factory()->create(['sku' => 'T-01', 'price' => 100000, 'silver_price' => 125000]);
        $mynd = Product::factory()->create(['sku' => '5033435134359', 'is_active' => true]);
        $other = Product::factory()->create(['sku' => 'OTHER-1', 'silver_price' => 50000]);

        $migration = require database_path('migrations/2026_12_15_000001_update_silver_prices_december_2026.php');
        $migration->up();

        $tens->refresh();
        $this->assertSame('122900.00', $tens->silver_price);
        $this->assertSame('100000.00', $tens->price);
        $this->assertFalse((bool) $mynd->refresh()->is_active);
        $this->assertSame('50000.00', $other->refresh()->silver_price);
    }
}
