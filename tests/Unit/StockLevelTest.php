<?php

namespace Tests\Unit;

use App\Modules\Catalog\Support\StockLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StockLevelTest extends TestCase
{
    #[DataProvider('quantities')]
    public function test_it_summarizes_stock(int|float|string|null $quantity, string $key, string $label): void
    {
        $level = StockLevel::fromQuantity($quantity);

        $this->assertSame($key, $level->key);
        $this->assertSame($label, $level->label);
    }

    /** @return array<string, array{int|float|string|null, string, string}> */
    public static function quantities(): array
    {
        return [
            'unknown' => [null, 'out', 'Sin stock'],
            'negative' => [-3, 'out', 'Sin stock'],
            'zero' => [0, 'out', 'Sin stock'],
            'one' => [1, 'low', 'Queda 1'],
            'ten is exact' => [10, 'low', 'Quedan 10'],
            'above ten' => [11, 'ok', 'Más de 10'],
            'exactly one hundred is not more than 100' => [100, 'ok', 'Más de 50'],
            'above one hundred' => ['101.0000', 'ok', 'Más de 100'],
            'above five hundred' => [12000, 'ok', 'Más de 500'],
        ];
    }
}
