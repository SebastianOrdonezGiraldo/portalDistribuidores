<?php

namespace App\Modules\Admin\Http\Requests;

use App\Modules\Shared\Enums\GoldThresholdBasis;
use App\Modules\Shared\Support\NumberInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class UpdateCommerceSettingsRequest extends FormRequest
{
    /** Above this it is a typing mistake; it also keeps the amount inside the integer column. */
    private const MAX_AMOUNT = 100_000_000;

    private const AMOUNTS = [
        'silver_min_order_amount' => 'el pedido mínimo Plata',
        'gold_min_order_amount' => 'el pedido mínimo Oro',
        'gold_pricing_threshold_amount' => 'el monto para precios Oro',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $percent = $this->input('silver_markup_percent');

        if (is_string($percent)) {
            $normalized = str_replace(',', '.', trim($percent));
            $this->merge(['silver_markup_percent' => $normalized]);
        }

        foreach (array_keys(self::AMOUNTS) as $field) {
            $this->merge([$field => NumberInput::normalize($this->input($field))]);
        }

        $this->merge([
            'silver_min_order_enabled' => $this->boolean('silver_min_order_enabled'),
            'gold_min_order_enabled' => $this->boolean('gold_min_order_enabled'),
            'gold_pricing_threshold_enabled' => $this->boolean('gold_pricing_threshold_enabled'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Legacy fields are optional for old API clients. They are retained in
            // the audit table, but no active price calculation uses them.
            'silver_markup_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'silver_rounding_multiple' => ['sometimes', 'nullable', 'integer', 'in:100,500,1000'],
            'silver_min_order_enabled' => ['required', 'boolean'],
            'silver_min_order_amount' => ['bail', 'required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'gold_min_order_enabled' => ['required', 'boolean'],
            'gold_min_order_amount' => ['bail', 'required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'gold_pricing_threshold_enabled' => ['required', 'boolean'],
            'gold_pricing_threshold_amount' => ['bail', 'required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'gold_pricing_threshold_basis' => ['required', 'string', Rule::enum(GoldThresholdBasis::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $amounts = [];

        foreach (self::AMOUNTS as $field => $name) {
            $amounts += [
                $field.'.required' => "Escribe {$name}.",
                $field.'.integer' => ucfirst($name).' debe ser un número sin decimales, por ejemplo 800.000.',
                $field.'.min' => ucfirst($name).' debe ser mayor que cero.',
                $field.'.max' => ucfirst($name).' no puede superar $'.number_format(self::MAX_AMOUNT, 0, ',', '.').'.',
            ];
        }

        return $amounts + [
            'silver_markup_percent.required' => 'El incremento del precio Plata es obligatorio.',
            'silver_markup_percent.numeric' => 'El incremento debe ser un número válido.',
            'silver_markup_percent.min' => 'El incremento no puede ser negativo.',
            'silver_markup_percent.max' => 'El incremento no puede superar el 100%.',
            'silver_markup_percent.decimal' => 'El incremento admite como máximo dos decimales.',
            'silver_rounding_multiple.required' => 'El múltiplo de redondeo es obligatorio.',
            'silver_rounding_multiple.integer' => 'El múltiplo de redondeo debe ser un entero.',
            'silver_rounding_multiple.in' => 'El múltiplo de redondeo debe ser $100, $500 o $1.000.',
            'gold_pricing_threshold_basis.Illuminate\Validation\Rules\Enum' => 'La base de evaluación del umbral Oro no es válida.',
        ];
    }

    /**
     * Convert the validated percentage string into integer basis points without float.
     *
     * Examples: "5" -> 500, "5.00" -> 500, "6.50" -> 650, "7.25" -> 725.
     */
    public function silverMarkupBasisPoints(?int $fallback = null): int
    {
        $value = $this->validated('silver_markup_percent');

        if ($value === null || $value === '') {
            if ($fallback !== null) {
                return $fallback;
            }

            throw new InvalidArgumentException('Porcentaje de incremento inválido.');
        }

        $raw = (string) $value;
        $raw = trim($raw);

        if ($raw === '' || ! preg_match('/^\d+(\.\d{1,2})?$/', $raw)) {
            throw new InvalidArgumentException('Porcentaje de incremento inválido.');
        }

        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');

        if (! ctype_digit($whole) || ! ctype_digit($fraction)) {
            throw new InvalidArgumentException('Porcentaje de incremento inválido.');
        }

        return ((int) $whole) * 100 + (int) $fraction;
    }

    public function silverRoundingMultiple(?int $fallback = null): int
    {
        $value = $this->validated('silver_rounding_multiple');

        if ($value === null || $value === '') {
            if ($fallback !== null) {
                return $fallback;
            }

            throw new InvalidArgumentException('Múltiplo de redondeo inválido.');
        }

        return (int) $value;
    }

    public function silverMinOrderEnabled(): bool
    {
        return (bool) $this->validated('silver_min_order_enabled');
    }

    public function silverMinOrderAmount(): int
    {
        return (int) $this->validated('silver_min_order_amount');
    }

    public function goldMinOrderEnabled(): bool
    {
        return (bool) $this->validated('gold_min_order_enabled');
    }

    public function goldMinOrderAmount(): int
    {
        return (int) $this->validated('gold_min_order_amount');
    }

    public function goldPricingThresholdEnabled(): bool
    {
        return (bool) $this->validated('gold_pricing_threshold_enabled');
    }

    public function goldPricingThresholdAmount(): int
    {
        return (int) $this->validated('gold_pricing_threshold_amount');
    }

    public function goldPricingThresholdBasis(): GoldThresholdBasis
    {
        return GoldThresholdBasis::from((string) $this->validated('gold_pricing_threshold_basis'));
    }
}
