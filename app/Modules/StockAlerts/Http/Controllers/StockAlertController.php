<?php

namespace App\Modules\StockAlerts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\StockAlerts\Http\Requests\StoreStockAlertRequest;
use App\Modules\StockAlerts\Models\StockAlert;
use App\Modules\StockAlerts\Services\StockAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StockAlertController extends Controller
{
    /** Product page to return to after signing in. */
    public const RETURN_URL_SESSION_KEY = 'stock_alerts.return_after_login';

    public function __construct(private readonly StockAlertService $alerts) {}

    /**
     * Pedir aviso de disponibilidad.
     *
     * @group Catalogo
     *
     * @bodyParam product_id integer required Producto agotado. Example: 10
     * @bodyParam variant_id integer Variante agotada. Example: 30
     * @bodyParam channels string[] required email, whatsapp. Example: ["email"]
     * @bodyParam phone string Celular, obligatorio con whatsapp. Example: 3001234567
     * @bodyParam whatsapp_consent boolean Aceptacion, obligatoria con whatsapp. Example: true
     *
     * @response 200 {"active":true,"message":"Te vamos a avisar."}
     * @response 401 {"requires_login":true}
     * @response 422 {"message":"El producto ya tiene unidades disponibles."}
     */
    public function store(StoreStockAlertRequest $request): JsonResponse
    {
        $productId = $request->integer('product_id');
        $variantId = $request->integer('variant_id') ?: null;
        $user = $request->user();

        if ($user === null) {
            $request->session()->put(self::RETURN_URL_SESSION_KEY, route('products.show', $productId, absolute: false));

            return response()->json([
                'requires_login' => true,
                'login_url' => route('login', absolute: false),
            ], 401);
        }

        abort_unless($user->isDistributor() && $user->isActive() && $user->hasVerifiedEmail() && $user->distributor?->isActive(), 403);

        $item = new StockAlert(['product_id' => $productId, 'product_variant_id' => $variantId]);

        if ($variantId === null && $item->product?->activeVariantsCollection()->isNotEmpty()) {
            throw ValidationException::withMessages(['variant_id' => 'Elige primero la opción que necesitas.']);
        }

        if ($item->itemIsAvailable()) {
            throw ValidationException::withMessages(['product_id' => 'El producto ya tiene unidades. Actualiza la página para agregarlo.']);
        }

        if ($request->wants('whatsapp') && ! $this->alerts->canUseWhatsapp($user)) {
            throw ValidationException::withMessages(['channels' => 'Por ahora solo podemos avisarte por correo.']);
        }

        $this->alerts->subscribe(
            $user,
            $productId,
            $variantId,
            $request->wants('email'),
            $request->wants('whatsapp') ? (string) $request->validated('phone') : null,
        );

        return response()->json(['active' => true, 'message' => 'Te vamos a avisar cuando haya unidades.']);
    }

    /**
     * Cancelar aviso de disponibilidad.
     *
     * @group Catalogo
     *
     * @authenticated
     *
     * @bodyParam product_id integer required Producto. Example: 10
     * @bodyParam variant_id integer Variante. Example: 30
     *
     * @response 200 {"active":false,"message":"Aviso cancelado."}
     */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
        ]);

        $this->alerts->cancel(
            $request->user(),
            (int) $data['product_id'],
            isset($data['variant_id']) ? (int) $data['variant_id'] : null,
        );

        return response()->json(['active' => false, 'message' => 'Aviso cancelado.']);
    }
}
