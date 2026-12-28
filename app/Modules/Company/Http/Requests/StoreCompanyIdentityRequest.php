<?php

namespace App\Modules\Company\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyIdentityRequest extends FormRequest
{
    protected $errorBag = 'identity';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'requested_name' => ['required', 'string', 'max:120'],
            'requested_nit' => [
                'required', 'string', 'max:40', 'regex:/^\d+$/',
                Rule::unique('distributors', 'nit')->ignore($this->user()?->distributor_id),
            ],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'requested_name.required' => 'Escribe la Razón Social.',
            'requested_nit.required' => 'Escribe el NIT.',
            'requested_nit.regex' => 'El NIT debe contener solo números.',
            'requested_nit.unique' => 'No podemos usar ese NIT. Revísalo o escríbele a tu asesor.',
            'reason.required' => 'Cuéntanos por qué necesitas el cambio.',
        ];
    }

    /** @return array<string, array<string, string>> */
    public function bodyParameters(): array
    {
        return [
            'requested_name' => ['description' => 'Nueva razon social.', 'example' => 'Distribuciones Demo SAS'],
            'requested_nit' => ['description' => 'Nuevo NIT, solo numeros.', 'example' => '900123456'],
            'reason' => ['description' => 'Motivo del cambio.', 'example' => 'La empresa cambio de razon social.'],
        ];
    }
}
