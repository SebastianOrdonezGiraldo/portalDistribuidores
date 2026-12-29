<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class UpdateTierTextsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Benefits are written one per line. */
    protected function prepareForValidation(): void
    {
        $lines = preg_split('/\R/u', (string) $this->input('benefits')) ?: [];

        $this->merge([
            'benefits_list' => array_values(array_filter(array_map(fn (string $line): string => Str::squish($line), $lines), filled(...))),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'price_label' => ['required', 'string', 'max:40'],
            'price_note' => ['nullable', 'string', 'max:80'],
            'benefits_intro' => ['nullable', 'string', 'max:300'],
            'benefits_list' => ['required', 'array', 'max:8'],
            'benefits_list.*' => ['string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'price_label.required' => 'Escribe el texto destacado.',
            'price_label.max' => 'El texto destacado admite hasta 40 caracteres.',
            'price_note.max' => 'La frase admite hasta 80 caracteres.',
            'benefits_intro.max' => 'El mensaje admite hasta 300 caracteres.',
            'benefits_list.required' => 'Escribe al menos un beneficio.',
            'benefits_list.max' => 'Puedes escribir hasta 8 beneficios.',
            'benefits_list.*.max' => 'Cada beneficio admite hasta 120 caracteres.',
        ];
    }

    /** @return array{price_label: string, price_note: ?string, benefits_intro: ?string, benefits: list<string>} */
    public function texts(): array
    {
        $data = $this->validated();

        return [
            'price_label' => $data['price_label'],
            'price_note' => $data['price_note'] ?? null,
            'benefits_intro' => $data['benefits_intro'] ?? null,
            'benefits' => array_values($data['benefits_list']),
        ];
    }
}
