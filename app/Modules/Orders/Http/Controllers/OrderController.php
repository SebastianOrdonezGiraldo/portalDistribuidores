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
use App\Modules\Orders\Support\GuestOrderAccess;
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

    private const UNCONFIRMED_CHECKOUT_MESSAGE = 'Revisa el resumen de tu pedido y confírmalo de nuevo desde el checkout.';

    private const STALE_CHECKOUT_MESSAGE = 'Este checkout ya no corresponde a tu carrito actual: el pedido pudo haberse registrado ya o el carrito cambió. Revisa tus pedidos o tu carrito antes de continuar.';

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
     * @bodyParam idempotency_key string Identidad del carrito que se muestra en el checkout (tambien header Idempotency-Key). Un reintento para un carrito ya convertido devuelve el pedido original. Example: cart-42
     * @bodyParam cart_fingerprint string Huella del contenido del carrito al renderizar el checkout. Example: 3f1a...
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

        // The key identifies the cart instance (CartService::checkoutKey()): every tab
        // or device rendering checkout for the same cart posts the same key, and the
        // cart is consumed with the order, so one cart can become only one order.
        $postedKey = $request->validated('idempotency_key');
        $postedFingerprint = $request->validated('cart_fingerprint');
        $currentKey = $cartService->checkoutKey();

        // Both are rendered by the current checkout. A form without them (an older
        // page, a client that did not read checkout) has no identity: it never
        // creates an order, it goes back to checkout with the cart untouched.
        if (! is_string($postedKey) || ! is_string($postedFingerprint)) {
            return redirect()
                ->route($currentKey !== null ? 'checkout.show' : 'cart.index')
                ->withErrors(self::UNCONFIRMED_CHECKOUT_MESSAGE)
                ->withInput();
        }

        if ($postedKey !== $currentKey) {
            // The cart this form was rendered for no longer exists: it was already
            // turned into an order (retry, double click, other tab) or replaced.
            $existing = $createOrderAction->findSubmittedOrder($user, $postedKey);

            if ($existing !== null && $this->canReplayOrder($existing)) {
                return $this->redirectToSubmittedOrder($existing);
            }

            return redirect()
                ->route($currentKey !== null ? 'checkout.show' : 'cart.index')
                ->withErrors(self::STALE_CHECKOUT_MESSAGE);
        }

        if (! hash_equals($cartService->fingerprint(), $postedFingerprint)) {
            return redirect()
                ->route('checkout.show')
                ->withErrors('Tu carrito cambió desde que abriste el checkout. Revisa el resumen y confirma de nuevo.');
        }

        $requiresApproval = $user !== null && $user->orderRequiresApproval();

        $items = $cartService->items()->map(fn (array $line) => [
            'product_id' => $line['product']->id,
            'variant_id' => $line['variant']?->id,
            'qty' => $line['qty'],
            'unit_label' => $line['unit_label'],
        ])->all();

        $data = CreateOrderData::fromArray(array_merge($request->validated(), [
            'items' => $items,
            'requires_approval' => $requiresApproval,
            // Server-derived, never the posted value: old forms without a key and
            // API clients get the same one-cart-one-order guarantee.
            'idempotency_key' => $currentKey,
            'guest_session_hash' => $cartService->guestSessionHash(),
        ]));

        // The exact database cart read above is locked and verified first in the
        // order transaction and deleted last (carts → products → cart_items). A
        // concurrent request either sees that cart or the committed order, a cart
        // changed meanwhile aborts the order, and no clear() runs after the commit
        // (another device may already own a new cart).
        $lockCart = $cartService->isPersistent() ? fn () => $cartService->lockCheckedOutCart() : null;
        $consumeCart = $cartService->isPersistent() ? fn () => $cartService->deleteCheckedOutCart() : null;

        try {
            $order = $createOrderAction->execute($user, $data, $lockCart, $consumeCart);
        } catch (DuplicateOrderSubmissionException $duplicate) {
            // Lost the race against a concurrent request for the same cart.
            if ($this->canReplayOrder($duplicate->order)) {
                return $this->redirectToSubmittedOrder($duplicate->order);
            }

            return redirect()->route('cart.index')->withErrors(self::STALE_CHECKOUT_MESSAGE);
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage())->withInput();
        }

        $this->rememberGuestOrder($order);

        if (! $cartService->isPersistent()) {
            $cartService->clear();
        }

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

        if (in_array((int) $order->id, $guestOrderIds, true)) {
            return true;
        }

        // Guest orders also carry the hash of the session that placed them, so the
        // same browser keeps access if its session payload was lost/overwritten. The
        // link is only honoured within one session lifetime from the order: an
        // expired or abandoned session id cannot recover the order later. Logging
        // in/out revokes it (GuestOrderAccess::revokeForSession), durably: an order
        // committed after the revocation is refused too.
        return $user === null
            && $order->user_id === null
            && is_string($order->guest_session_hash)
            && $order->created_at->greaterThan(now()->subMinutes((int) config('session.lifetime', 120)))
            && hash_equals($order->guest_session_hash, GuestOrderAccess::hashFor(session()->getId()))
            && ! GuestOrderAccess::isRevoked($order->guest_session_hash);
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
     * without touching the current cart or issuing another upload token
     * (orders.show issues one on demand).
     */
    private function redirectToSubmittedOrder(Order $order): RedirectResponse
    {
        if ($order->status === OrderStatus::PendingApproval) {
            return redirect()
                ->route('empresa.orders.show', $order)
                ->with('status', 'Esta solicitud ya había sido enviada. Queda pendiente de aprobación por el administrador de tu empresa.');
        }

        return redirect()
            ->route('orders.submitted', ['order' => $order])
            ->with('status', 'Este pedido ya había sido registrado. No se creó un pedido duplicado.');
    }

    /**
     * A replay never grants access: the requester must already be able to see the
     * order (owner, or guest session that created it). A key alone is not a credential.
     */
    private function canReplayOrder(Order $order): bool
    {
        return $this->canAccessOrder($order);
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
