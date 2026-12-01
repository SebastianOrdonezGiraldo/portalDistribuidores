<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Orders\Actions\CreateOrderAction;
use App\Modules\Orders\DTOs\CreateOrderData;
use App\Modules\Orders\Exceptions\DuplicateOrderSubmissionException;
use App\Modules\Orders\Http\Requests\StoreOrderRequest;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\Cart\CartService;
use App\Modules\Orders\Services\OrderAdvisorResolver;
use App\Modules\Orders\Services\OrderPdfGenerator;
use App\Modules\Orders\Services\Payment\OrderPaymentService;
use App\Modules\Orders\Services\Payment\PaymentReceiptUploadService;
use App\Modules\Orders\Services\Payment\PaymentUploadTokenService;
use App\Modules\Orders\Support\PaymentReceiptUploadLimits;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    private const GUEST_ORDERS_SESSION_KEY = 'orders.guest_access';

    private const SESSION_EXPIRED_MESSAGE = 'Tu sesión expiró o ya no es válida. Inicia sesión para continuar con tu pedido.';

    /**
     * Crear pedido/cotizacion desde el carrito.
     *
     * Crea el pedido, limpia el carrito y dispara generacion de PDF/notificaciones por evento.
     *
     * @group Carrito y pedidos
     *
     * @unauthenticated
     *
     * @bodyParam contact_name string required Nombre de contacto. Example: Ana Perez
     * @bodyParam contact_email string required Correo de contacto. Example: ana@example.com
     * @bodyParam phone string required Telefono. Example: 3001234567
     * @bodyParam company_name string required Empresa. Example: Distribuciones Medicas SAS
     * @bodyParam company_nit string required NIT/Cedula numerico. Example: 900123456
     * @bodyParam company_address string required Direccion. Example: Calle 100 # 10-20
     * @bodyParam city string required Ciudad. Example: Bogota
     * @bodyParam department string required Departamento configurado. Example: Cundinamarca
     * @bodyParam notes string Notas del pedido. Example: Entregar en recepcion
     * @bodyParam idempotency_key string Clave UUID unica por envio de checkout (tambien header Idempotency-Key). Reintentos con la misma clave devuelven el pedido original. Example: 0b9f0c8e-3c1a-4f7e-9a51-2d0f6c4b7e11
     *
     * @response 302 {"redirect":"orders.submitted|empresa.orders.show|cart.index"}
     * @response 403 {"message":"Rol sin permisos para crear pedidos"}
     * @response 422 {"message":"Datos invalidos o carrito vacio"}
     * @response 429 {"message":"Has realizado demasiados intentos."}
     */
    public function store(
        StoreOrderRequest $request,
        CartService $cartService,
        CreateOrderAction $createOrderAction,
    ): RedirectResponse {
        /** @var User|null $user */
        $user = $request->user();

        if ($user && ! $user->canCreateOrders()) {
            return redirect()->route('empresa.dashboard')
                ->withErrors('Tu rol de empresa no permite crear pedidos.');
        }

        $idempotencyKey = $request->validated('idempotency_key');

        // A retry of an already processed submission must answer with the original
        // order even though the cart was cleared by the first request.
        try {
            $existing = $createOrderAction->findSubmittedOrder($user, $idempotencyKey);
        } catch (DomainException $exception) {
            return redirect()->route('checkout.show')->withErrors($exception->getMessage());
        }

        if ($existing !== null) {
            return $this->redirectToSubmittedOrder($existing, $cartService);
        }

        $requiresApproval = $user !== null && $user->orderRequiresApproval();

        $items = $cartService->items()->map(fn (array $line) => [
            'product_id' => $line['product']->id,
            'variant_id' => $line['variant']?->id,
            'qty' => $line['qty'],
            'unit_label' => $line['unit_label'],
        ])->all();

        if ($items === []) {
            return redirect()->route('cart.index')->withErrors('No hay productos en el carrito.');
        }

        $data = CreateOrderData::fromArray(array_merge($request->validated(), [
            'items' => $items,
            'requires_approval' => $requiresApproval,
        ]));

        try {
            $order = $createOrderAction->execute($request->user(), $data);
        } catch (DuplicateOrderSubmissionException $duplicate) {
            // Lost the race against a concurrent request with the same key: the
            // winner clears the cart and issues the upload token; do not repeat it.
            return $this->redirectToSubmittedOrder($duplicate->order, $cartService);
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage())->withInput();
        }

        $this->rememberGuestOrder($order);
        $cartService->clear();

        $paymentUploadUrl = null;

        if ($order->requiresManualPayment()) {
            $plainToken = app(OrderPaymentService::class)->issueUploadTokenBestEffort($order);

            if ($plainToken) {
                $paymentUploadUrl = app(PaymentUploadTokenService::class)->uploadUrl($order, $plainToken);
                session()->flash('payment_upload_url', $paymentUploadUrl);
                session()->flash('payment_upload_token', $plainToken);
            }
        }

        if ($requiresApproval) {
            return redirect()
                ->route('empresa.orders.show', $order)
                ->with('status', 'Solicitud enviada. Queda pendiente de aprobación por el administrador de tu empresa.');
        }

        // El PDF y el email de notificación se gestionan vía el evento OrderPlaced
        // que dispara CreateOrderAction. Ver GenerateOrderPdfListener.

        $statusMessage = $order->requiresManualPayment()
            ? 'Pedido creado. Sube tu comprobante de pago para continuar.'
            : 'Orden creada correctamente. Estamos procesando la cotización.';

        return redirect()
            ->route('orders.submitted', ['order' => $order])
            ->with('status', $statusMessage);
    }

    /**
     * Ver confirmacion de pedido creado.
     *
     * @group Carrito y pedidos
     *
     * @unauthenticated
     *
     * @urlParam order integer required ID del pedido. Example: 100
     *
     * @response 200 {"content":"Vista HTML de confirmacion"}
     * @response 302 {"redirect":"login"}
     * @response 403 {"message":"No autorizado"}
     */
    public function submitted(Order $order, OrderAdvisorResolver $advisorResolver): View|RedirectResponse
    {
        if (! $this->canAccessOrder($order)) {
            return $this->unauthorizedOrderAccessResponse();
        }

        $order->loadMissing('items');

        return view('orders.submitted', [
            'order' => $order,
            'advisorSnapshot' => $advisorResolver->snapshotFor($order),
            'currentOrderAdvisor' => $advisorResolver->currentForOrder($order),
        ]);
    }

    /**
     * Ver detalle de pedido.
     *
     * @group Carrito y pedidos
     *
     * @unauthenticated
     *
     * @urlParam order integer required ID del pedido. Example: 100
     *
     * @response 200 {"content":"Vista HTML del pedido"}
     * @response 302 {"redirect":"login"}
     * @response 403 {"message":"No autorizado"}
     */
    public function show(Order $order, OrderAdvisorResolver $advisorResolver): View|RedirectResponse
    {
        if (! $this->canAccessOrder($order)) {
            return $this->unauthorizedOrderAccessResponse();
        }

        $order->loadMissing('items', 'distributor', 'user', 'statusHistory.actor');

        $paymentUploadUrl = session('payment_upload_url');
        $paymentUploadToken = session('payment_upload_token');

        if ($order->requiresManualPayment()
            && $order->payment_status->allowsReceiptUpload()
            && ! $paymentUploadUrl) {
            $plainToken = app(OrderPaymentService::class)->issueUploadTokenBestEffort($order);

            if ($plainToken) {
                $paymentUploadToken = $plainToken;
                $paymentUploadUrl = app(PaymentUploadTokenService::class)->uploadUrl($order, $plainToken);
            }
        }

        return view('orders.show', [
            'order' => $order,
            'paymentUploadUrl' => $paymentUploadUrl,
            'paymentUploadToken' => $paymentUploadToken,
            'receiptMaxSizeLabel' => PaymentReceiptUploadLimits::maxSizeLabel(),
            'advisorSnapshot' => $advisorResolver->snapshotFor($order),
            'currentOrderAdvisor' => $advisorResolver->currentForOrder($order),
        ]);
    }

    /**
     * JSON poll endpoint for payment_status (same-device + cross-device sync).
     */
    public function paymentStatus(Order $order): JsonResponse|RedirectResponse
    {
        if (! $this->canAccessOrder($order)) {
            return $this->unauthorizedOrderAccessResponse();
        }

        return response()->json([
            'payment_status' => $order->payment_status->value,
            'payment_status_label' => $order->payment_status->label(),
            'order_status' => $order->status->value,
            'allows_upload' => $order->payment_status->allowsReceiptUpload(),
            'expires_at' => $order->payment_reservation_expires_at?->toIso8601String(),
            'receipt_uploaded_at' => $order->payment_receipt_uploaded_at?->toIso8601String(),
        ]);
    }

    public function uploadPaymentReceipt(
        Request $request,
        Order $order,
        PaymentReceiptUploadService $uploadService,
    ): RedirectResponse {
        if (! $this->canAccessOrder($order)) {
            return $this->unauthorizedOrderAccessResponse();
        }

        $request->validate([
            'receipt' => [
                'required',
                'file',
                'max:'.PaymentReceiptUploadLimits::maxSizeKb(),
                'mimes:jpg,jpeg,png,gif,webp,pdf',
            ],
        ], [
            'receipt.required' => 'Adjunta el comprobante de pago.',
            'receipt.mimes' => 'El comprobante debe ser imagen (JPG, PNG, WEBP) o PDF.',
            'receipt.max' => 'El comprobante no puede superar '.PaymentReceiptUploadLimits::maxSizeLabel().'.',
        ]);

        try {
            $uploadService->upload($order, $request->file('receipt'));
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return back()->with('status', 'Comprobante recibido. Estamos confirmando tu pago.');
    }

    public function regeneratePaymentUploadLink(
        Order $order,
        PaymentUploadTokenService $tokenService,
        OrderPaymentService $paymentService,
    ): RedirectResponse {
        if (! $this->canAccessOrder($order)) {
            return $this->unauthorizedOrderAccessResponse();
        }

        if (! $order->payment_status->allowsReceiptUpload()) {
            return back()->withErrors('Este pedido ya no acepta comprobantes de pago.');
        }

        if ($order->payment_reservation_expires_at === null
            || $order->payment_reservation_expires_at->isPast()) {
            $order->update([
                'payment_reservation_expires_at' => now()->addMinutes($paymentService->reservationTtlMinutes()),
            ]);
        }

        $plain = $tokenService->regenerate($order);
        $url = $tokenService->uploadUrl($order, $plain);

        return back()
            ->with('status', 'Nuevo enlace generado para subir el comprobante desde tu celular.')
            ->with('payment_upload_url', $url)
            ->with('payment_upload_token', $plain);
    }

    /**
     * Descargar PDF del pedido.
     *
     * Genera el PDF si no existe y devuelve descarga desde el disco privado configurado.
     *
     * @group Carrito y pedidos
     *
     * @unauthenticated
     *
     * @urlParam order integer required ID del pedido. Example: 100
     *
     * @response 200 {"content":"Descarga binaria PDF"}
     * @response 302 {"redirect":"back|login"}
     * @response 403 {"message":"No autorizado"}
     */
    public function downloadPdf(Order $order, OrderPdfGenerator $pdfGenerator): StreamedResponse|RedirectResponse
    {
        if (! $this->canAccessOrder($order)) {
            return $this->unauthorizedOrderAccessResponse();
        }

        $path = $pdfGenerator->generate($order);

        if ($order->pdf_path !== $path) {
            $order->update(['pdf_path' => $path]);
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(OrderPdfGenerator::diskName());

        if (! $disk->exists($path)) {
            return back()->withErrors('No fue posible generar el PDF de la cotización.');
        }

        return $disk->download($path, $order->oc_number.'.pdf');
    }

    private function canAccessOrder(Order $order): bool
    {
        $user = Auth::user();

        if ($user?->isAdmin()) {
            return true;
        }

        if ($user?->isDistributor() && $user->distributor_id === $order->distributor_id) {
            return true;
        }

        if ($user && $order->user_id === $user->id) {
            return true;
        }

        $guestOrderIds = collect(session(self::GUEST_ORDERS_SESSION_KEY, []))
            ->map(fn ($id) => (int) $id)
            ->all();

        return in_array((int) $order->id, $guestOrderIds, true);
    }

    private function unauthorizedOrderAccessResponse(): RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->guest(route('login'))->with('status', self::SESSION_EXPIRED_MESSAGE);
        }

        abort(403);
    }

    /**
     * Response for a repeated submission: same destination as the original one,
     * without issuing another upload token (orders.show issues one on demand).
     *
     * The cart is cleared only when it still holds exactly the submitted lines:
     * that is the leftover of the original submission (e.g. it failed after the
     * commit), while a cart refilled with something else is a new purchase.
     */
    private function redirectToSubmittedOrder(Order $order, CartService $cartService): RedirectResponse
    {
        if ($this->cartMatchesOrder($cartService, $order)) {
            $cartService->clear();
        }

        if ($order->user_id === null) {
            // The concurrent original request may save the session after this one.
            $this->rememberGuestOrder($order);
        }

        if ($order->status === OrderStatus::PendingApproval) {
            return redirect()
                ->route('empresa.orders.show', $order)
                ->with('status', 'Esta solicitud ya había sido enviada. Queda pendiente de aprobación por el administrador de tu empresa.');
        }

        return redirect()
            ->route('orders.submitted', ['order' => $order])
            ->with('status', 'Este pedido ya había sido registrado. No se creó un pedido duplicado.');
    }

    private function cartMatchesOrder(CartService $cartService, Order $order): bool
    {
        $cartLines = $cartService->items()
            ->map(fn (array $line): string => $line['product']->id.':'.($line['variant']?->id ?? '-').':'.(int) $line['qty'])
            ->sort()
            ->values()
            ->all();

        if ($cartLines === []) {
            return false;
        }

        $orderLines = $order->items()
            ->get(['product_id', 'product_variant_id', 'qty'])
            ->map(fn ($item): string => $item->product_id.':'.($item->product_variant_id ?? '-').':'.(int) $item->qty)
            ->sort()
            ->values()
            ->all();

        return $cartLines === $orderLines;
    }

        private function rememberGuestOrder(Order $order): void
    {
        $guestOrderIds = collect(session(self::GUEST_ORDERS_SESSION_KEY, []))
            ->map(fn ($id) => (int) $id)
            ->push((int) $order->id)
            ->unique()
            ->values()
            ->all();

        session([self::GUEST_ORDERS_SESSION_KEY => $guestOrderIds]);
    }
}
