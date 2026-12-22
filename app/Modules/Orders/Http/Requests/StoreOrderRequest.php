<?php

namespace App\Modules\Orders\Http\Requests;

use App\Modules\Shared\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // API clients (future mobile app) may send the cart key as a header.
        if (! $this->filled('idempotency_key') && $this->hasHeader('Idempotency-Key')) {
            $this->merge(['idempotency_key' => (string) $this->header('Idempotency-Key')]);
        }

        if (! $this->filled('checkout_intent')) {
            $this->merge(['checkout_intent' => 'quote']);
        }

        // Legal name and NIT come from the company, whatever was posted: they only change
        // with an admin's permission. A company without NIT still types it here.
        $company = $this->user()?->distributor;

        $this->merge(array_filter([
            'company_name' => $company?->name,
            'company_nit' => $company?->nit,
        ], filled(...)));
    }

    /**
     * Shared with the checkout, which shows this data collapsed only when it is already valid.
     *
     * @param  bool  $registeredNit  the NIT is the company's own, which may be older than the numbers-only rule
     * @return array<string, array<int, mixed>>
     */
    public static function deliveryRules(bool $registeredNit = false): array
    {
        return [
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'string', 'email', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'company_name' => ['required', 'string', 'max:120'],
            'company_nit' => ['required', 'string', 'max:40', ...($registeredNit ? [] : ['regex:/^\d+$/'])],
            'company_address' => ['required', 'string', 'max:180'],
            'city' => ['required', 'string', 'max:120'],
            'department' => ['required', 'string', 'max:120', Rule::in(config('locations.colombia_departments', []))],
        ];
    }

    public function rules(): array
    {
        $intent = (string) $this->input('checkout_intent', 'quote');

        $rules = [
            ...self::deliveryRules(filled($this->user()?->distributor?->nit)),
            'notes' => ['nullable', 'string', 'max:1000'],
            'save_address' => ['nullable', 'boolean'],
            'address_name' => ['nullable', 'required_if_accepted:save_address', 'string', 'max:120'],
            // Nullable: checkout pages rendered by the previous release do not send them.
            'idempotency_key' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'cart_fingerprint' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'checkout_intent' => ['required', 'string', Rule::in(['quote', 'pay'])],
            'payment_method' => [
                Rule::requiredIf(fn () => $intent === 'pay'),
                'nullable',
                'string',
                Rule::in(PaymentMethod::values()),
            ],
        ];

        return $rules;
    }

    public function bodyParameters(): array
    {
        return [
            'contact_name' => [
                'description' => 'Nombre de la persona de contacto.',
                'example' => 'Ana Gomez',
            ],
            'contact_email' => [
                'description' => 'Correo de contacto para la cotizacion.',
                'example' => 'compras@example.com',
            ],
            'phone' => [
                'description' => 'Telefono de contacto.',
                'example' => '+57 300 123 4567',
            ],
            'company_name' => [
                'description' => 'Razon social o nombre de la empresa solicitante.',
                'example' => 'Distribuciones Demo SAS',
            ],
            'company_nit' => [
                'description' => 'NIT o cedula, solo numeros.',
                'example' => '900123456',
            ],
            'company_address' => [
                'description' => 'Direccion de la empresa.',
                'example' => 'Calle 10 #20-30',
            ],
            'city' => [
                'description' => 'Ciudad de entrega o contacto.',
                'example' => 'Bogota',
            ],
            'department' => [
                'description' => 'Departamento colombiano configurado en el sistema.',
                'example' => 'Cundinamarca',
            ],
            'notes' => [
                'description' => 'Notas opcionales para el pedido.',
                'example' => 'Entregar en horario de oficina.',
            ],
            'save_address' => [
                'description' => 'Guarda la direccion como sucursal para proximos pedidos.',
                'example' => false,
            ],
            'address_name' => [
                'description' => 'Nombre de la sucursal (requerido si save_address=true).',
                'example' => 'Bodega norte',
            ],
            'idempotency_key' => [
                'description' => 'Identidad del carrito mostrada en el checkout (CartService::checkoutKey); tambien se acepta el header Idempotency-Key. Si ese carrito ya se convirtio en pedido, el reintento devuelve el pedido original.',
                'example' => 'cart-42',
            ],
            'cart_fingerprint' => [
                'description' => 'Huella SHA-256 del contenido del carrito al renderizar el checkout; si cambio, se pide revisar el checkout.',
                'example' => str_repeat('a', 64),
            ],
            'checkout_intent' => [
                'description' => 'quote = solo cotizar; pay = pagar ahora.',
                'example' => 'quote',
            ],
            'payment_method' => [
                'description' => 'Método de pago manual (requerido si checkout_intent=pay).',
                'example' => 'bancolombia',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'company_nit.regex' => 'El NIT/Cédula debe contener solo números.',
            'address_name.required_if_accepted' => 'Ponle un nombre a la dirección que quieres guardar.',
            'department.in' => 'Selecciona un departamento válido.',
            'checkout_intent.in' => 'Selecciona si deseas cotizar o pagar.',
            'payment_method.required' => 'Selecciona un método de pago.',
            'payment_method.in' => 'Método de pago no válido.',
        ];
    }
}
