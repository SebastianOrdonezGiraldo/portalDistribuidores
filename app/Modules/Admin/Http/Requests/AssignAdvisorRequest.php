<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignAdvisorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'distributor_ids' => ['required', 'array', 'max:100'],
            'distributor_ids.*' => ['integer', 'distinct', Rule::exists('distributors', 'id')],
            'assign_advisor_id' => ['required', 'integer', Rule::exists('commercial_advisors', 'id')->where('is_active', true)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'distributor_ids.required' => 'Selecciona al menos una empresa.',
            'assign_advisor_id.required' => 'Elige el asesor que vas a asignar.',
            'assign_advisor_id.exists' => 'El asesor elegido no está disponible.',
        ];
    }
}
