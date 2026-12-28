<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Actions\UpdateOrderAction;
use App\Modules\Orders\DTOs\AdvisorData;
use App\Modules\Orders\Http\Requests\UpdateOrderRequest;
use App\Modules\Orders\Jobs\GenerateOrderPdfJob;
use App\Modules\Orders\Jobs\SendOrderStatusNoticeJob;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPaymentReview;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Orders\Queries\OrderEditCatalogOptionsQuery;
use App\Modules\Orders\Services\OrderInventoryService;
use App\Modules\Orders\Services\OrderPdfGenerator;
use App\Modules\Orders\Services\OrderStatusTransitionService;
use App\Modules\Orders\Services\Payment\OrderPaymentService;
use App\Modules\Orders\Services\Payment\PaymentReceiptUploadService;
use App\Modules\Orders\Services\QuoteExpiryService;
use App\Modules\Shared\Enums\OrderEditor;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\OrderStatusNotice;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class OrderAdminController extends Controller
{
    /**
     * Listar pedidos en admin.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @queryParam q string Busqueda por OC, empresa, contacto o correo. Example: OC-2026
     * @queryParam status string Estado del pedido. Example: submitted
     * @queryParam quote string expires_today: vencen hoy; expired: ya vencieron. Example: expires_today
     * @queryParam advisor string ID del asesor del cliente, o none para clientes sin asesor. Example: 1
     * @queryParam distributor_id integer ID de distribuidor. Example: 7
     * @queryParam date_from date Fecha inicial. Example: 2026-01-01
     * @queryParam date_to date Fecha final. Example: 2026-01-31
     * @queryParam sort string Orden. Example: newest
     * @queryParam per_page integer Tamano de pagina. Example: 20
     *
     * @response 200 {"content":"Vista HTML de pedidos admin"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Filtros invalidos"}
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Order::class);

        $statusOptions = array_map(fn (OrderStatus $status) => $status->value, OrderStatus::cases());
        $paymentStatusOptions = array_map(
            fn (PaymentStatus $status) => $status->value,
            PaymentStatus::adminFilterable(),
        );
        $sortOptions = ['newest', 'oldest', 'amount_desc', 'amount_asc', 'receipt_oldest'];
        $perPageOptions = [20, 50, 100];
        $advisors = CommercialAdvisor::query()->orderBy('name')->get(['id', 'name']);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in($statusOptions)],
            'payment_status' => ['nullable', 'string', Rule::in($paymentStatusOptions)],
            'quote' => ['nullable', 'string', Rule::in(['expires_today', 'expired'])],
            'advisor' => ['nullable', 'string', Rule::in(['none', ...$advisors->modelKeys()])],
            'distributor_id' => ['nullable', 'integer', 'exists:distributors,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'sort' => ['nullable', 'string', Rule::in($sortOptions)],
            'per_page' => ['nullable', 'integer', Rule::in($perPageOptions)],
        ]);

        $reviewingPayments = ($filters['payment_status'] ?? null) === PaymentStatus::Confirming->value;
        $filters = array_filter($filters, fn ($value) => $value !== null);

        $filters = array_merge([
            'q' => null,
            'status' => null,
            'payment_status' => null,
            'quote' => null,
            'advisor' => null,
            'distributor_id' => null,
            'date_from' => null,
            'date_to' => null,
            // Receipts are a queue: whoever has waited longest goes first.
            'sort' => $reviewingPayments ? 'receipt_oldest' : 'newest',
            'per_page' => 20,
        ], $filters);

        $searchQuery = Order::query()
            ->when(! empty($filters['q']), function ($query) use ($filters) {
                $term = trim((string) $filters['q']);

                $query->where(function ($subQuery) use ($term) {
                    $subQuery
                        ->whereLike('oc_number', "%{$term}%")
                        ->orWhereLike('company_name', "%{$term}%")
                        ->orWhereLike('company_nit', "%{$term}%")
                        ->orWhereLike('contact_name', "%{$term}%")
                        ->orWhereLike('contact_email', "%{$term}%")
                        ->orWhereLike('phone', "%{$term}%");
                });
            })
            ->when(! empty($filters['distributor_id']), fn ($query) => $query->where('distributor_id', $filters['distributor_id']))
            // The advisor who serves the client today, also for old orders.
            ->when($filters['advisor'] === 'none', fn ($query) => $query->whereDoesntHave('distributor.commercialAdvisor'))
            ->when(is_numeric($filters['advisor']), fn ($query) => $query->whereHas(
                'distributor',
                fn ($distributor) => $distributor->where('commercial_advisor_id', (int) $filters['advisor']),
            ))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['date_to']));

        $filteredQuery = (clone $searchQuery)
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when($reviewingPayments, fn ($query) => $query->withPaymentToReview())
            ->when($filters['quote'] === 'expires_today', fn ($query) => $query->withQuoteExpiringToday())
            ->when($filters['quote'] === 'expired', fn ($query) => $query->withExpiredQuote())
            ->when(
                ! $reviewingPayments && ! empty($filters['payment_status']),
                fn ($query) => $query->where('payment_status', $filters['payment_status']),
            );

        $orders = (clone $filteredQuery)
            ->with('distributor.commercialAdvisor')
            ->when($filters['sort'] === 'newest', fn ($query) => $query->latest())
            ->when($filters['sort'] === 'oldest', fn ($query) => $query->oldest())
            ->when($filters['sort'] === 'amount_desc', fn ($query) => $query->orderByDesc('total_amount')->orderByDesc('created_at'))
            ->when($filters['sort'] === 'receipt_oldest', fn ($query) => $query->orderBy('payment_receipt_uploaded_at')->orderBy('id'))
            ->when($filters['sort'] === 'amount_asc', fn ($query) => $query->orderBy('total_amount')->orderByDesc('created_at'))
            ->paginate((int) $filters['per_page'])
            ->withQueryString();

        // Tab counters ignore the selected tab, so the others never drop to zero.
        $statusCounts = (clone $searchQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusSummary = collect(OrderStatus::cases())
            ->mapWithKeys(fn (OrderStatus $status) => [$status->value => (int) ($statusCounts[$status->value] ?? 0)]);

        $metrics = [
            'total_orders' => $orders->total(),
            'all_orders' => $statusSummary->sum(),
            'total_amount' => (float) (clone $filteredQuery)->notClosed()->sum('total_amount'),
            'closed_orders' => (clone $filteredQuery)->count() - (clone $filteredQuery)->notClosed()->count(),
            'payments_to_review' => (clone $searchQuery)->withPaymentToReview()->count(),
            'quotes_expiring_today' => (clone $searchQuery)->withQuoteExpiringToday()->count(),
            'quotes_expired' => (clone $searchQuery)->withExpiredQuote()->count(),
        ];

        $activeFiltersCount = collect([
            $filters['q'],
            $filters['status'],
            $filters['payment_status'],
            $filters['quote'],
            $filters['advisor'],
            $filters['distributor_id'],
            $filters['date_from'],
            $filters['date_to'],
        ])->filter(fn ($value) => filled($value))->count();

        return view('admin.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'statusOptions' => $statusOptions,
            'paymentStatusOptions' => $paymentStatusOptions,
            'sortOptions' => $sortOptions,
            'perPageOptions' => $perPageOptions,
            'advisors' => $advisors,
            'distributors' => Distributor::query()->orderBy('name')->get(['id', 'name']),
            'statusSummary' => $statusSummary,
            'metrics' => $metrics,
            'activeFiltersCount' => $activeFiltersCount,
        ]);
    }

    /**
     * Ver pedido en admin.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam order integer required ID de pedido. Example: 100
     *
     * @response 200 {"content":"Vista HTML del pedido admin"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Pedido no encontrado"}
     */
    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        $order->load('items', 'distributor.commercialAdvisor', 'user', 'statusHistory.actor', 'paymentReviews.reviewer', 'inventoryHolds');

        $items = $order->items;

        $totals = [
            'items_count' => $items->count(),
            'units_total' => (float) $items->sum('qty'),
            'subtotals_total' => (float) $items->sum('subtotal'),
        ];

        $hasFinancialGap = abs($totals['subtotals_total'] - (float) $order->total_amount) > 0.01;
        $needsPaymentFirst = fn (OrderStatus $status): bool => ! $order->isPaymentSettled()
            && in_array($status, [OrderStatus::Sold, OrderStatus::Dispatched], true);
        $allowedStatuses = collect($order->status->nextAllowedStatuses());
        $nextStatuses = $allowedStatuses
            ->reject($needsPaymentFirst)
            ->map(fn (OrderStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'requires_note' => $status->requiresTransitionNote(),
                'cta' => $this->transitionCtaLabel($status),
            ])
            ->values();

        $timeline = $this->buildOrderTimeline($order);
        // The next step of an expired quote is to reactivate it; selling it stays in the other actions.
        $recommendedAction = $order->isQuoteExpired() ? null : $this->buildRecommendedAction($order->status, $nextStatuses);
        $customerWhatsapp = (new AdvisorData($order->contact_name, null, $order->phone))
            ->whatsappUrl("Hola {$order->contact_name}, te escribo de Import Corporal Medical por ".($order->requiresManualPayment() ? 'tu pedido' : 'tu cotización')." {$order->oc_number}.");

        return view('admin.orders.show', [
            'order' => $order,
            'totals' => $totals,
            'hasFinancialGap' => $hasFinancialGap,
            'nextStatuses' => $nextStatuses,
            'receiptAvailable' => $this->receiptFileExists($order),
            'paymentBlocksProgress' => $allowedStatuses->contains($needsPaymentFirst),
            'timeline' => $timeline,
            'recommendedAction' => $recommendedAction,
            'customerWhatsapp' => $customerWhatsapp,
        ]);
    }

    public function validatePayment(
        Request $request,
        Order $order,
        OrderPaymentService $paymentService,
    ): RedirectResponse {
        $this->authorize('update', $order);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $paymentService->validate($order, $actor);
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return back()->with('status', "Pago de {$order->oc_number} validado.");
    }

    public function rejectPayment(
        Request $request,
        Order $order,
        OrderPaymentService $paymentService,
    ): RedirectResponse {
        $this->authorize('update', $order);

        $payload = $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ], [
            'note.required' => 'Escribe el motivo del rechazo: el cliente lo recibirá por correo.',
        ]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $paymentService->reject($order, $actor, $payload['note']);
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return back()->with('status', "Comprobante de {$order->oc_number} rechazado. El cliente puede subir uno nuevo.");
    }

    public function downloadPaymentReceipt(Request $request, Order $order): StreamedResponse|RedirectResponse
    {
        $this->authorize('view', $order);

        if (! filled($order->payment_receipt_path)) {
            return back()->withErrors('Este pedido no tiene comprobante de pago.');
        }

        $disk = Storage::disk(PaymentReceiptUploadService::diskName());

        if (! $disk->exists($order->payment_receipt_path)) {
            return back()->withErrors('No se encontró el archivo del comprobante.');
        }

        // Shown next to the amount in the order page. Only types a browser renders safely.
        $contentType = $order->paymentReceiptPreviewType();

        if ($request->boolean('inline') && $contentType !== null) {
            return $disk->response($order->payment_receipt_path, null, [
                'Content-Type' => $contentType,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=300',
            ]);
        }

        return $disk->download(
            $order->payment_receipt_path,
            $order->payment_receipt_filename ?: ('comprobante-'.$order->oc_number)
        );
    }

    private function receiptFileExists(Order $order): bool
    {
        if (! filled($order->payment_receipt_path)) {
            return false;
        }

        try {
            return Storage::disk(PaymentReceiptUploadService::diskName())->exists($order->payment_receipt_path);
        } catch (Throwable) {
            return false;
        }
    }

    private function buildOrderTimeline(Order $order): Collection
    {
        $timeline = $order->statusHistory
            ->map(function (OrderStatusHistory $event): array {
                return [
                    'title' => $event->title(),
                    'description' => $event->note,
                    'actor' => $event->actor->name ?? 'Automático',
                    'at' => $event->created_at,
                ];
            })
            ->values();

        if ($timeline->isEmpty()) {
            $timeline = collect([
                [
                    'title' => 'Pedido creado',
                    'description' => null,
                    'actor' => 'Automático',
                    'at' => $order->created_at,
                ],
            ]);
        }

        $payments = $order->paymentReviews->map(fn (OrderPaymentReview $review): array => [
            'title' => $review->decision === OrderPaymentReview::VALIDATED ? 'Pago validado' : 'Comprobante rechazado',
            'description' => $review->note ? 'Motivo: '.$review->note : null,
            'actor' => $review->reviewer->name ?? 'Usuario eliminado',
            'at' => $review->created_at,
        ]);

        return $timeline->toBase()->concat($payments)->sortByDesc('at')->values();
    }

    private function buildRecommendedAction(OrderStatus $currentStatus, Collection $nextStatuses): ?array
    {
        $recommendedTransition = match ($currentStatus) {
            OrderStatus::PendingApproval => OrderStatus::Submitted->value,
            OrderStatus::Submitted => OrderStatus::Sold->value,
            OrderStatus::Sold => OrderStatus::Dispatched->value,
            OrderStatus::Dispatched => OrderStatus::Delivered->value,
            OrderStatus::Rejected => OrderStatus::PendingApproval->value,
            default => null,
        };

        if ($recommendedTransition === null) {
            return null;
        }

        $target = $nextStatuses->firstWhere('value', $recommendedTransition);

        if (! is_array($target)) {
            return null;
        }

        return $target;
    }

    private function transitionCtaLabel(OrderStatus $targetStatus): string
    {
        return match ($targetStatus) {
            OrderStatus::Submitted => 'Registrar pedido',
            OrderStatus::Sold => 'Marcar como vendido',
            OrderStatus::Dispatched => 'Marcar como despachado',
            OrderStatus::Delivered => 'Marcar como entregado',
            OrderStatus::PendingApproval => 'Reingresar a revisión',
            OrderStatus::Cancelled => 'Cancelar pedido',
            OrderStatus::Rejected => 'Rechazar pedido',
            default => 'Marcar como '.mb_strtolower($targetStatus->label()),
        };
    }

    public function edit(Order $order, OrderEditCatalogOptionsQuery $catalogOptionsQuery): View|RedirectResponse
    {
        $this->authorize('update', $order);

        if (! $order->status->canBeEditedByAdmin()) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->withErrors('Este pedido no puede editarse en su estado actual.');
        }

        $order->load('items.product', 'items.productVariant', 'distributor');

        return view('admin.orders.edit', [
            'order' => $order,
            'departments' => config('locations.colombia_departments', []),
            'catalogOptions' => $order->paymentLocksItems() ? [] : $catalogOptionsQuery->execute($order),
            'pricingRule' => $catalogOptionsQuery->pricingRule($order),
        ]);
    }

    /**
     * Actualizar pedido desde admin.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam order integer required ID de pedido. Example: 100
     *
     * @bodyParam contact_name string required Contacto. Example: Ana Perez
     * @bodyParam contact_email string required Correo. Example: ana@example.com
     * @bodyParam phone string required Telefono. Example: 3001234567
     * @bodyParam company_name string required Empresa. Example: Distribuciones Medicas SAS
     * @bodyParam company_nit string required NIT. Example: 900123456
     * @bodyParam company_address string required Direccion. Example: Calle 100 # 10-20
     * @bodyParam city string required Ciudad. Example: Bogota
     * @bodyParam department string required Departamento. Example: Cundinamarca
     * @bodyParam items array required Items existentes.
     * @bodyParam new_items array Items nuevos desde catalogo.
     *
     * @response 302 {"redirect":"admin.orders.show"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function update(
        UpdateOrderRequest $request,
        Order $order,
        UpdateOrderAction $updateOrderAction,
    ): RedirectResponse {
        $this->authorize('update', $order);

        if (! $order->status->canBeEditedByAdmin()) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->withErrors('Este pedido no puede editarse en su estado actual.');
        }

        try {
            $order = $updateOrderAction->execute($order, $request->validated(), $request->user(), OrderEditor::Admin);
        } catch (DomainException $exception) {
            return back()
                ->withInput()
                ->withErrors($exception->getMessage());
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', "Pedido {$order->oc_number} actualizado correctamente.");
    }

    /**
     * Cambiar estado de pedido.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam order integer required ID de pedido. Example: 100
     *
     * @bodyParam status string required Estado destino. Example: sold
     * @bodyParam note string Nota de transicion. Example: Validado con compras
     * @bodyParam tracking_number string Numero de guia, al despachar. Example: 2258298191
     * @bodyParam shipping_carrier string Transportadora, al despachar. Example: Servientrega
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Estado invalido o transicion no permitida"}
     */
    public function updateStatus(
        Request $request,
        Order $order,
        OrderStatusTransitionService $transitionService,
    ): RedirectResponse {
        $this->authorize('update', $order);

        $payload = $request->validate([
            'status' => ['required', 'string', Rule::in(array_map(fn (OrderStatus $status) => $status->value, OrderStatus::cases()))],
            'note' => ['nullable', 'string', 'max:500'],
            ...$this->shippingRules(),
        ]);

        $targetStatus = OrderStatus::from($payload['status']);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $transitionService->transition(
                $order,
                $targetStatus,
                $actor,
                $payload['note'] ?? null,
                $payload['tracking_number'] ?? null,
                $payload['shipping_carrier'] ?? null,
            );
        } catch (DomainException $exception) {
            return back()
                ->withInput()
                ->withErrors($exception->getMessage());
        }

        $notice = OrderStatusNotice::forStatus($targetStatus);
        $notifies = $notice !== null && filled($order->contact_email);

        if ($notifies) {
            SendOrderStatusNoticeJob::dispatch($order->id, $notice, $payload['note'] ?? null);
        }

        return back()->with('status', "Pedido {$order->oc_number} actualizado a {$targetStatus->label()}."
            .($notifies ? ' Le avisamos al cliente por correo.' : ''));
    }

    /**
     * Agregar o corregir la guia de un pedido despachado.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam order integer required ID de pedido. Example: 100
     *
     * @bodyParam tracking_number string required Numero de guia. Example: 2258298191
     * @bodyParam shipping_carrier string Transportadora. Example: Servientrega
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function updateShipping(
        Request $request,
        Order $order,
        OrderStatusTransitionService $transitionService,
    ): RedirectResponse {
        $this->authorize('update', $order);

        $payload = $request->validate($this->shippingRules(required: true));

        /** @var User $actor */
        $actor = $request->user();

        try {
            $changed = $transitionService->updateShipping($order, $actor, $payload['tracking_number'], $payload['shipping_carrier'] ?? null);
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors($exception->getMessage());
        }

        if (! $changed) {
            return back()->with('status', 'La guía ya estaba guardada con esos datos.');
        }

        $notifies = filled($order->contact_email);

        if ($notifies) {
            SendOrderStatusNoticeJob::dispatch($order->id, OrderStatusNotice::ShippingUpdated);
        }

        return back()->with('status', "Guía de {$order->oc_number} guardada.".($notifies ? ' Le avisamos al cliente por correo.' : ''));
    }

    /** @return array<string, list<string>> */
    private function shippingRules(bool $required = false): array
    {
        return [
            'tracking_number' => [$required ? 'required' : 'nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'shipping_carrier' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * Descargar PDF de pedido desde admin.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam order integer required ID de pedido. Example: 100
     *
     * @response 200 {"content":"Descarga binaria PDF"}
     * @response 302 {"redirect":"back","message":"PDF en generacion"}
     * @response 403 {"message":"No autorizado"}
     */
    public function reactivateQuote(Request $request, Order $order, QuoteExpiryService $quotes): RedirectResponse
    {
        $this->authorize('update', $order);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $quotes->reactivate($order, $actor);
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return back()->with('status', "Cotización {$order->oc_number} reactivada por 1 día.");
    }

    public function downloadPdf(Order $order, OrderPdfGenerator $pdfGenerator): StreamedResponse|RedirectResponse
    {
        $this->authorize('view', $order);

        $path = $pdfGenerator->generate($order);

        if ($order->pdf_path !== $path) {
            $order->update(['pdf_path' => $path]);
        }

        $disk = Storage::disk(OrderPdfGenerator::diskName());

        if (! $disk->exists($path)) {
            GenerateOrderPdfJob::dispatch($order->id);

            return back()->withErrors('PDF en generación. Intenta nuevamente en unos segundos.');
        }

        return $disk->download($path, $order->oc_number.'.pdf');
    }

    /**
     * Eliminar pedido.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam order integer required ID de pedido. Example: 100
     *
     * @response 302 {"redirect":"admin.orders.index|back"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Pedido no encontrado"}
     * @response 422 {"message":"No se pudo eliminar por relaciones existentes"}
     */
    public function destroy(Order $order, OrderInventoryService $inventoryService): RedirectResponse
    {
        $this->authorize('delete', $order);

        $pathsToDelete = collect([
            $order->pdf_path,
            'orders/'.$order->oc_number.'.pdf',
        ])->filter()->unique()->values();

        $orderNumber = $order->oc_number;
        $receiptDirectory = 'orders/payment-receipts/'.$order->id;

        try {
            DB::transaction(function () use ($order, $inventoryService): void {
                $inventoryService->releaseForOrder($order, auth()->user(), 'order_deleted');
                $order->delete();
            });
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? '');

            if (in_array($sqlState, ['23000', '23001', '23503'], true)) {
                return back()->with('error', 'No se pudo eliminar el pedido porque está relacionado con otros registros.');
            }

            throw $exception;
        }

        foreach ($pathsToDelete as $path) {
            foreach (collect([OrderPdfGenerator::diskName(), 'public'])->unique() as $diskName) {
                if (Storage::disk($diskName)->exists($path)) {
                    Storage::disk($diskName)->delete($path);
                }
            }
        }

        try {
            Storage::disk(PaymentReceiptUploadService::diskName())->deleteDirectory($receiptDirectory);
        } catch (Throwable $exception) {
            Log::warning('payment.receipt_directory_delete_failed', [
                'directory' => $receiptDirectory,
                'message' => $exception->getMessage(),
            ]);
        }

        return redirect()->route('admin.orders.index')->with('status', "Pedido {$orderNumber} eliminado.");
    }
}
