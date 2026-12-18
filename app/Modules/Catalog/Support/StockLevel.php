<?php

namespace App\Modules\Catalog\Support;

/**
 * Stock summary for product cards: a rounded-down range for healthy stock,
 * the exact count once it is low enough to affect an order.
 */
final readonly class StockLevel
{
    private const array RANGES = [500, 100, 50, 20, 10];

    private function __construct(
        /** 'ok', 'low' or 'out'. */
        public string $key,
        public string $label,
    ) {}

    public static function fromQuantity(int|float|string|null $quantity): self
    {
        $stock = is_numeric($quantity) ? (float) $quantity : 0.0;

        if ($stock <= 0) {
            return new self('out', 'Sin stock');
        }

        foreach (self::RANGES as $threshold) {
            if ($stock > $threshold) {
                return new self('ok', "Más de {$threshold}");
            }
        }

        $units = max(1, (int) floor($stock));

        return new self('low', $units === 1 ? 'Queda 1' : "Quedan {$units}");
    }
}
