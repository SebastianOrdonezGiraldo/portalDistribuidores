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
            'is_default' => ['nullable', 'boolean'],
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
            'is_default' => [
                'description' => 'Marca la sucursal como predeterminada para la empresa.',
                'example' => true,
            ],
        ];
    }
}
