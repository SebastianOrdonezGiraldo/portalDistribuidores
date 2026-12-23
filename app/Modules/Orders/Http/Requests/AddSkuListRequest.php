<?php

namespace App\Modules\Orders\Http\Requests;

use App\Modules\Orders\Actions\AddSkuListToCartAction;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class AddSkuListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sku_list' => ['bail', 'required', 'string', 'max:20000', function (string $attribute, string $value, Closure $fail): void {
                if (preg_match_all('/^.*\S.*$/mu', $value) > AddSkuListToCartAction::MAX_LINES) {
                    $fail('Puedes agregar hasta '.AddSkuListToCartAction::MAX_LINES.' líneas a la vez. Divide la lista en dos.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sku_list.required' => 'Escribe al menos un SKU y su cantidad.',
            'sku_list.max' => 'La lista es muy larga. Divídela en dos.',
        ];
    }

    /** @return array<string, array<string, string>> */
    public function bodyParameters(): array
    {
        return [
            'sku_list' => [
                'description' => 'Una línea por producto: SKU y cantidad, separados por espacio, tabulación, coma o punto y coma.',
                'example' => "EL-06 10\nEL-05 50",
            ],
        ];
    }
}
