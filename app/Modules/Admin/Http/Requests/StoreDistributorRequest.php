<?php

namespace App\Modules\Admin\Http\Requests;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Shared\Enums\DistributorStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDistributorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'nit' => $this->nitRules(),
            'status' => ['required', 'string', Rule::in(array_map(
                static fn (DistributorStatus $status) => $status->value,
                DistributorStatus::cases(),
            ))],
            // An active client always has someone attending it.
            'commercial_advisor_id' => [
                'nullable',
                Rule::requiredIf($this->willBeActive()),
                'integer',
                Rule::exists('commercial_advisors', 'id')->where(function ($query): void {
                    if ($this->willBeActive()) {
                        $query->where('is_active', true);
                    }
                }),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nit.regex' => 'El NIT debe contener solo números.',
            'nit.unique' => 'Otra empresa ya tiene ese NIT.',
            'commercial_advisor_id.required' => 'Elige el asesor comercial: una empresa activa debe tener uno.',
            'commercial_advisor_id.exists' => 'El asesor elegido no está disponible.',
        ];
    }

    /**
     * An unchanged NIT is accepted as it is: old records may have dashes.
     *
     * @return array<int, mixed>
     */
    private function nitRules(): array
    {
        $distributor = $this->route('distributor');
        $current = $distributor instanceof Distributor ? $distributor : null;

        if ($current !== null && $current->nit === $this->input('nit')) {
            return ['sometimes', 'nullable', 'string'];
        }

        return ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^\d+$/', Rule::unique('distributors', 'nit')->ignore($current?->id)];
    }

    private function willBeActive(): bool
    {
        return $this->input('status') === DistributorStatus::Active->value;
    }

    public function bodyParameters(): array
    {
        return [
            'name' => [
                'description' => 'Nombre de la empresa distribuidora.',
                'example' => 'Distribuciones Demo SAS',
            ],
            'nit' => [
                'description' => 'NIT o cedula, solo numeros.',
                'example' => '900123456',
            ],
            'status' => [
                'description' => 'Estado operativo del distribuidor.',
                'example' => DistributorStatus::Active->value,
            ],
            'commercial_advisor_id' => [
                'description' => 'Asesor comercial asignado. Obligatorio cuando el estado es activo.',
                'example' => 1,
            ],
        ];
    }
}
