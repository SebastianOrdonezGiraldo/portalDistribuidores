<?php

namespace App\Modules\Catalog\Http\Requests\Concerns;

use App\Modules\Shared\Support\NumberInput;

/**
 * Lets prices and stock be written with thousands separators ("45.000").
 */
trait NormalizesProductAmounts
{
    protected function normalizeAmounts(): void
    {
        $fields = ['price', 'silver_price', 'stock'];
        $normalize = fn (array $row): array => array_map(
            NumberInput::normalize(...),
            array_intersect_key($row, array_flip($fields)),
        ) + $row;

        $amounts = $normalize($this->only($fields));

        if (is_array($this->input('variants'))) {
            $amounts['variants'] = array_map(
                fn (mixed $row): mixed => is_array($row) ? $normalize($row) : $row,
                $this->input('variants'),
            );
        }

        $this->merge($amounts);
    }
}
