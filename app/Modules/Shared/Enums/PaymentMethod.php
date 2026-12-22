<?php

namespace App\Modules\Shared\Enums;

enum PaymentMethod: string
{
    case Bancolombia = 'bancolombia';
    case Nequi = 'nequi';
    case Llave = 'llave';
    case Qr = 'qr';

    public function label(): string
    {
        $configured = config('commerce.payment.methods.'.$this->value.'.label');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return match ($this) {
            self::Bancolombia => 'Bancolombia',
            self::Nequi => 'Nequi',
            self::Llave => 'Llave',
            self::Qr => 'QR',
        };
    }

    /**
     * @return list<string>
     */
    public function instructionLines(): array
    {
        $lines = config('commerce.payment.methods.'.$this->value.'.lines', []);

        if (! is_array($lines)) {
            return ['Datos de pago pendientes de configurar.'];
        }

        return array_values(array_filter(array_map(
            static fn ($line) => is_string($line) ? trim($line) : '',
            $lines,
        )));
    }

    /**
     * Account number or key the customer copies into the bank app.
     *
     * @return array{label: string, value: string}|null
     */
    public function account(): ?array
    {
        $account = config('commerce.payment.methods.'.$this->value.'.account');
        $value = is_array($account) ? trim((string) ($account['value'] ?? '')) : '';

        if ($value === '') {
            return null;
        }

        return ['label' => (string) ($account['label'] ?? 'Número'), 'value' => $value];
    }

    /**
     * Instruction lines that do not repeat the account number.
     *
     * @return list<string>
     */
    public function supportingLines(): array
    {
        $account = $this->account()['value'] ?? null;

        return array_values(array_filter(
            $this->instructionLines(),
            static fn (string $line) => $account === null || ! str_contains($line, $account),
        ));
    }

    public function instructionImageUrl(): ?string
    {
        $path = config('commerce.payment.methods.'.$this->value.'.image');

        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', $path), '/');
        $absolute = public_path($relative);

        if (! is_file($absolute)) {
            return null;
        }

        return asset($relative);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $method) => $method->value, self::cases());
    }
}
