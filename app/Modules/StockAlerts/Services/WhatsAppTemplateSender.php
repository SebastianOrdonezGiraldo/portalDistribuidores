<?php

namespace App\Modules\StockAlerts\Services;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\StockAlerts\Exceptions\WhatsAppRejectedException;
use App\Modules\StockAlerts\Models\StockAlert;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sends the back-in-stock template through Meta's Cloud API, from the number of
 * the client's own advisor.
 */
class WhatsAppTemplateSender
{
    /** Throttling and outages on Meta's side; everything else is final. */
    private const RETRYABLE_CODES = [1, 2, 4, 80007, 130429, 131000, 131016, 131048, 131056, 133004];

    public function isEnabled(): bool
    {
        return (bool) config('services.whatsapp.enabled') && filled(config('services.whatsapp.token'));
    }

    public function senderIdFor(?Distributor $distributor): ?string
    {
        $advisor = $distributor?->commercialAdvisor;

        return $advisor?->is_active ? $advisor->whatsapp_phone_number_id : null;
    }

    /** Staging and local hold copies of real clients: only listed numbers get messages there. */
    public function mayReceive(string $phone): bool
    {
        return app()->isProduction()
            || in_array($phone, config('services.whatsapp.allowed_recipients', []), true);
    }

    /**
     * @return string Meta's message id.
     *
     * @throws WhatsAppRejectedException
     * @throws RequestException
     */
    public function sendBackInStock(StockAlert $alert): string
    {
        $distributor = $alert->user?->distributor;
        $senderId = $this->senderIdFor($distributor);

        if (! $this->isEnabled() || blank($senderId)) {
            throw new WhatsAppRejectedException('El asesor del cliente no tiene WhatsApp configurado.');
        }

        $response = Http::withToken((string) config('services.whatsapp.token'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(20)
            ->post('https://graph.facebook.com/'.config('services.whatsapp.version').'/'.$senderId.'/messages', [
                'messaging_product' => 'whatsapp',
                'to' => $alert->whatsapp_phone,
                'type' => 'template',
                'template' => [
                    'name' => config('services.whatsapp.back_in_stock_template'),
                    'language' => ['code' => config('services.whatsapp.template_language')],
                    'components' => [
                        ['type' => 'body', 'parameters' => array_map($this->textParameter(...), [
                            $alert->user->name,
                            $distributor->commercialAdvisor->name,
                            $alert->itemName(),
                            $alert->product?->sku,
                        ])],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [
                            $this->textParameter((string) $alert->product_id),
                        ]],
                    ],
                ],
            ]);

        $code = (int) $response->json('error.code');

        if ($response->serverError() || $response->status() === 429 || in_array($code, self::RETRYABLE_CODES, true)) {
            $response->throw();
        }

        $messageId = $response->json('messages.0.id');

        if (! $response->successful() || ! is_string($messageId)) {
            throw new WhatsAppRejectedException("Meta {$code}: ".$response->json('error.message', 'respuesta sin id de mensaje'));
        }

        return $messageId;
    }

    /**
     * Meta rejects parameters that are empty or contain line breaks.
     *
     * @return array{type: string, text: string}
     */
    private function textParameter(?string $text): array
    {
        return ['type' => 'text', 'text' => Str::limit(Str::squish((string) $text), 200) ?: '-'];
    }
}
