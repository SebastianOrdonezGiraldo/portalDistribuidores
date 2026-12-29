<?php

namespace App\Modules\Admin\Http\Requests;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\UserRole;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['bail', 'required', 'string', 'email', 'max:160', $this->emailIsFree(...)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'distributor_id' => [
                'exclude_unless:role,'.UserRole::Distributor->value,
                'bail',
                'required',
                'integer',
                $this->companyIsFree(...),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'distributor_id.required' => 'Elige la empresa del cliente.',
        ];
    }

    /**
     * @return array{name: string, email: string, role: UserRole, distributor_id: int|null}
     */
    public function account(): array
    {
        $companyId = $this->validated('distributor_id');

        return [
            'name' => $this->validated('name'),
            'email' => $this->validated('email'),
            'role' => UserRole::from($this->validated('role')),
            'distributor_id' => $companyId === null ? null : (int) $companyId,
        ];
    }

    /** The account being edited, when there is one. */
    protected function editedAccount(): ?User
    {
        return null;
    }

    private function emailIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = User::query()
            ->whereRaw('LOWER(email) = ?', [(string) $value])
            ->whereKeyNot($this->editedAccount()?->id)
            ->exists();

        if ($taken) {
            $fail('Ese correo ya lo usa otra cuenta.');
        }
    }

    private function companyIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $current = $this->editedAccount();

        if ($current !== null && $current->distributor_id === (int) $value) {
            return;
        }

        $company = Distributor::query()->where('status', DistributorStatus::Active->value)->find((int) $value);

        if ($company === null) {
            $fail('Elige una empresa activa.');
        } elseif ($company->user()->exists()) {
            $fail('Esa empresa ya tiene cuenta de acceso.');
        }
    }

    public function bodyParameters(): array
    {
        return [
            'name' => [
                'description' => 'Nombre del usuario.',
                'example' => 'Ana Gomez',
            ],
            'email' => [
                'description' => 'Correo unico para iniciar sesion.',
                'example' => 'ana@example.com',
            ],
            'role' => [
                'description' => 'Rol asignado al usuario.',
                'example' => UserRole::Distributor->value,
            ],
            'distributor_id' => [
                'description' => 'ID de la empresa activa y sin cuenta, cuando el rol es distribuidor.',
                'example' => 7,
            ],
        ];
    }
}
