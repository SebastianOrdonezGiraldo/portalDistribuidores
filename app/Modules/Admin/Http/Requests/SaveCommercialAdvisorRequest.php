<?php

namespace App\Modules\Admin\Http\Requests;

use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Support\AdvisorWhatsappNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCommercialAdvisorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Each advisor has its own form on the page; errors go back to the one submitted. */
    protected function prepareForValidation(): void
    {
        $advisor = $this->advisor();
        $this->errorBag = 'advisor_'.($advisor === null ? 'new' : $advisor->id);

        $rawWhatsapp = trim((string) $this->input('whatsapp'));

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => strtolower(trim((string) $this->input('email'))),
            'whatsapp' => AdvisorWhatsappNormalizer::normalize($rawWhatsapp) ?? $rawWhatsapp,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:120'],
            'whatsapp' => [
                'required',
                'string',
                'regex:/^[1-9]\d{7,14}$/',
                Rule::unique('commercial_advisors', 'whatsapp')->ignore($this->advisor()),
            ],
            'whatsapp_phone_number_id' => ['nullable', 'string', 'regex:/^\d{6,40}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del asesor es obligatorio.',
            'email.required' => 'El correo del asesor es obligatorio.',
            'email.email' => 'El correo del asesor no es válido.',
            'whatsapp.required' => 'El WhatsApp del asesor es obligatorio.',
            'whatsapp.regex' => 'El WhatsApp debe ser un número internacional válido.',
            'whatsapp_phone_number_id.regex' => 'El ID del número en Meta solo lleva dígitos.',
            'whatsapp.unique' => 'Ya hay un asesor con ese WhatsApp.',
        ];
    }

    private function advisor(): ?CommercialAdvisor
    {
        $advisor = $this->route('advisor');

        return $advisor instanceof CommercialAdvisor ? $advisor : null;
    }
}
