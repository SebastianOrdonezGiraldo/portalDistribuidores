<?php

namespace App\Modules\Company\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            // Complete, so checkout never asks for them again.
            'address' => ['required', 'string', 'max:180'],
            'city' => ['required', 'string', 'max:120'],
            'department' => ['required', 'string', Rule::in(config('locations.colombia_departments', []))],
            // Empty: the company's own contact receives there.
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'department.required' => 'Selecciona un departamento.',
            'department.in' => 'Selecciona un departamento válido.',
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'name' => [
                'description' => 'Nombre interno de la sucursal.',
                'example' => 'Principal',
            ],
            'address' => [
                'description' => 'Direccion de la sucursal.',
                'example' => 'Calle 10 #20-30',
            ],
            'city' => [
                'description' => 'Ciudad de la sucursal.',
                'example' => 'Bogota',
            ],
            'department' => [
                'description' => 'Departamento colombiano configurado en el sistema.',
                'example' => 'Cundinamarca',
            ],
            'contact_name' => [
                'description' => 'Quien recibe en la sucursal, si no es el contacto de la empresa.',
                'example' => 'Pedro Ruiz',
            ],
            'phone' => [
                'description' => 'Telefono de quien recibe.',
                'example' => '3001234567',
            ],
            'is_default' => [
                'description' => 'Marca la sucursal como predeterminada para la empresa.',
                'example' => true,
            ],
        ];
    }
}
