<?php

namespace App\Modules\StockAlerts\Http\Requests;

use App\Modules\Orders\Support\AdvisorWhatsappNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = trim((string) $this->input('phone'));

        $this->merge(['phone' => AdvisorWhatsappNormalizer::normalize($phone) ?? $phone]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $item = [
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)],
            'variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')
                    ->where('product_id', $this->integer('product_id'))
                    ->where('is_active', true),
            ],
        ];

        // A guest only sends the item, to be brought back to it after signing in.
        if ($this->user() === null) {
            return $item;
        }

        return [
            ...$item,
            'channels' => ['required', 'array'],
            'channels.*' => [Rule::in(['email', 'whatsapp'])],
            'phone' => [Rule::excludeIf(! $this->wants('whatsapp')), 'required', 'regex:/^573\d{9}$/'],
            'whatsapp_consent' => [Rule::excludeIf(! $this->wants('whatsapp')), 'accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'product_id.exists' => 'El producto no está disponible en el catálogo.',
            'channels.required' => 'Elige al menos una forma de avisarte.',
            'phone.required' => 'Escribe tu celular para avisarte por WhatsApp.',
            'phone.regex' => 'Escribe un celular colombiano de 10 dígitos, por ejemplo 300 123 4567.',
            'whatsapp_consent.accepted' => 'Acepta recibir el aviso por WhatsApp.',
        ];
    }

    public function wants(string $channel): bool
    {
        return in_array($channel, (array) $this->input('channels'), true);
    }
}
