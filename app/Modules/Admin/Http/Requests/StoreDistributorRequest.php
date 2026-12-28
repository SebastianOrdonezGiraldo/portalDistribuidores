<?php

namespace App\Modules\Admin\Http\Requests;

use App\Models\User;
use App\Modules\Shared\Enums\DistributorStatus;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * New company and, with send_invitation, the account of its contact.
 */
class StoreDistributorRequest extends UpdateDistributorRequest
{
    public function rules(): array
    {
        $rules = [
            // Every company starts in Plata; the tier is changed later, with its history.
            ...Arr::except(parent::rules(), 'tier'),
            'status' => ['sometimes', 'required', Rule::in([DistributorStatus::Active->value, DistributorStatus::PendingReview->value])],
            'send_invitation' => ['sometimes', 'boolean'],
        ];

        if ($this->boolean('send_invitation')) {
            $rules['status'][] = Rule::in([DistributorStatus::Active->value]);
            $rules['contact_name'] = ['required', 'string', 'max:120'];
            $rules['contact_email'] = ['required', 'string', 'email', 'max:120', function (string $attribute, mixed $value, Closure $fail): void {
                if (User::query()->whereRaw('LOWER(email) = ?', [Str::lower(trim((string) $value))])->exists()) {
                    $fail('Ese correo ya lo usa otra cuenta del portal.');
                }
            }];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'contact_name.required' => 'Escribe el nombre del contacto para invitarlo.',
            'contact_email.required' => 'Escribe el correo del contacto para enviarle la invitación.',
        ];
    }

    protected function needsAdvisor(): bool
    {
        return $this->input('status', DistributorStatus::Active->value) === DistributorStatus::Active->value;
    }

    public function bodyParameters(): array
    {
        return [
            ...Arr::except(parent::bodyParameters(), 'tier'),
            'status' => ['description' => 'active (por defecto) o pending_review.', 'example' => DistributorStatus::Active->value],
            'send_invitation' => ['description' => 'Crea la cuenta del contacto y le envia el enlace para su contrasena.', 'example' => true],
        ];
    }
}
