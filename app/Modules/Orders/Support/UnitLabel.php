<?php

namespace App\Modules\Orders\Support;

/**
 * Quantity with its unit. "unidad" agrees in number; other units (caja, par…) stay as captured.
 */
final class UnitLabel
{
    public static function format(int $quantity, ?string $unit): string
    {
        $unit = trim((string) $unit);

        if ($unit === '' || in_array(mb_strtolower($unit), ['unidad', 'unidades'], true)) {
            $unit = $quantity === 1 ? 'unidad' : 'unidades';
        }

        return number_format($quantity, 0, ',', '.').' '.$unit;
    }
}
