<?php

namespace App\Modules\Admin\Http\Requests;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Support\Nit;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Company data. The status is not here on purpose: see DistributorStatusService.
 */
class UpdateDistributorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** "900.123.456-8" is saved as "900123456". */
    protected function prepareForValidation(): void
    {
        $nit = $this->input('nit');

        if (is_string($nit) && $nit !== $this->company()?->nit) {
            $this->merge(['nit' => Nit::normalize($nit) ?? trim($nit)]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'nit' => $this->nitRules(),
            'commercial_advisor_id' => $this->advisorRules(),
            'tier' => ['sometimes', 'required', Rule::enum(DistributorTier::class)],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_email' => ['sometimes', 'nullable', 'string', 'email', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'address' => ['sometimes', 'nullable', 'string', 'max:180'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            // Old companies may keep a department written by hand.
            'department' => ['sometimes', 'nullable', 'string', Rule::in(array_filter([
                ...config('locations.colombia_departments', []),
                $this->company()?->department,
            ]))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nit.regex' => 'Revisa el NIT: el número o su dígito de verificación no es correcto.',
            'commercial_advisor_id.required' => 'Elige el asesor comercial: una empresa activa debe tener uno.',
            'commercial_advisor_id.exists' => 'El asesor elegido no está disponible.',
            'department.in' => 'Selecciona un departamento válido.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'Razón Social',
            'contact_name' => 'nombre del contacto',
            'contact_email' => 'correo del contacto',
            'phone' => 'teléfono',
        ];
    }

    protected function company(): ?Distributor
    {
        $distributor = $this->route('distributor');

        return $distributor instanceof Distributor ? $distributor : null;
    }

    /** An active client always has someone attending it. */
    protected function needsAdvisor(): bool
    {
        return $this->company()?->isActive() ?? false;
    }

    /** @return array<int, mixed> */
    private function advisorRules(): array
    {
        return [
            'nullable',
            Rule::requiredIf($this->needsAdvisor()),
            'integer',
            Rule::exists('commercial_advisors', 'id')->where(function ($query): void {
                if ($this->needsAdvisor()) {
                    $query->where('is_active', true);
                }
            }),
        ];
    }

    /**
     * An unchanged NIT is accepted as it is: old records may have dashes.
     *
     * @return array<int, mixed>
     */
    private function nitRules(): array
    {
        $current = $this->company();

        if ($current !== null && $current->nit === $this->input('nit')) {
            return ['sometimes', 'nullable', 'string'];
        }

        return ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^\d+$/', function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            if (Nit::isTaken((string) $value, $current?->id)) {
                $fail('Otra empresa ya tiene ese NIT.');
            }
        }];
    }

    /** @return array<string, array<string, mixed>> */
    public function bodyParameters(): array
    {
        return [
            'name' => ['description' => 'Razon Social de la empresa distribuidora.', 'example' => 'Distribuciones Demo SAS'],
            'nit' => ['description' => 'NIT o cedula, con o sin digito de verificacion.', 'example' => '900123456'],
            'commercial_advisor_id' => ['description' => 'Asesor comercial asignado. Obligatorio en empresas activas.', 'example' => 1],
            'tier' => ['description' => 'Nivel comercial (plata u oro).', 'example' => DistributorTier::Silver->value],
            'contact_name' => ['description' => 'Nombre del contacto principal.', 'example' => 'Ana Gomez'],
            'contact_email' => ['description' => 'Correo del contacto principal.', 'example' => 'compras@example.com'],
            'phone' => ['description' => 'Telefono del contacto.', 'example' => '3001234567'],
            'address' => ['description' => 'Direccion de la empresa.', 'example' => 'Calle 10 #20-30'],
            'city' => ['description' => 'Ciudad.', 'example' => 'Bogota'],
            'department' => ['description' => 'Departamento colombiano configurado en el sistema.', 'example' => 'Cundinamarca'],
        ];
    }
}
