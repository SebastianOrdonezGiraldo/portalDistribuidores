<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Http\Requests\AssignAdvisorRequest;
use App\Modules\Admin\Http\Requests\StoreDistributorRequest;
use App\Modules\Admin\Http\Requests\UpdateDistributorRequest;
use App\Modules\Admin\Http\Requests\UpdateDistributorTierRequest;
use App\Modules\AuthAccess\Enums\NoticeResult;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\AuthAccess\Queries\DistributorSearch;
use App\Modules\AuthAccess\Services\AccountInvitationService;
use App\Modules\AuthAccess\Services\DistributorStatusService;
use App\Modules\AuthAccess\Services\DistributorTierService;
use App\Modules\Company\Models\CompanyIdentityRequest;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DistributorAdminController extends Controller
{
    private const RECENT_ORDERS_LIMIT = 5;

    private const HISTORY_LIMIT = 20;

    private const WITHOUT_ADVISOR = 'none';

    /** Remembers the list the admin came from, so "Volver" keeps its search. */
    private const LIST_SESSION_KEY = 'admin.distributors.list';

    /** Tabs of the list: the filters each one stands for. */
    private const INDEX_TABS = [
        'all' => [],
        'pending' => ['status' => 'pending_review'],
        'without_advisor' => ['status' => 'active', 'advisor' => self::WITHOUT_ADVISOR],
        'active' => ['status' => 'active'],
        'suspended' => ['status' => 'suspended'],
        'gold' => ['tier' => 'oro'],
    ];

    /**
     * Listar distribuidores.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @queryParam q string Nombre, NIT, contacto, correo, telefono o ciudad. Example: Distribuciones
     * @queryParam status string Estado exacto. Example: active
     * @queryParam relation string with_users, without_users, with_orders, without_orders. Example: with_users
     * @queryParam advisor string ID del asesor, o none para empresas sin asesor. Example: 1
     * @queryParam sort string Orden. Example: newest
     * @queryParam per_page integer Tamano de pagina. Example: 15
     *
     * @response 200 {"content":"Vista HTML de distribuidores"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Filtros invalidos"}
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Distributor::class);

        $statusOptions = $this->statusLabels();
        $relationOptions = ['with_users', 'without_users', 'with_orders', 'without_orders'];
        $sortOptions = ['newest', 'oldest', 'name_asc', 'name_desc', 'orders_desc'];
        $perPageOptions = [15, 30, 60];
        $tierOptions = $this->tierLabels();
        $advisors = CommercialAdvisor::query()->orderBy('name')->get();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(array_keys($statusOptions))],
            'relation' => ['nullable', 'string', Rule::in($relationOptions)],
            'tier' => ['nullable', 'string', Rule::enum(DistributorTier::class)],
            'advisor' => ['nullable', 'string', Rule::in([self::WITHOUT_ADVISOR, ...$advisors->modelKeys()])],
            'sort' => ['nullable', 'string', Rule::in($sortOptions)],
            'per_page' => ['nullable', 'integer', Rule::in($perPageOptions)],
        ]);

        $filters = array_merge([
            'q' => null,
            'status' => null,
            'relation' => null,
            'tier' => null,
            'advisor' => null,
            'sort' => 'newest',
            'per_page' => 15,
        ], $filters);

        $distributors = Distributor::query()
            ->when(filled($filters['q']), fn ($query) => DistributorSearch::apply($query, (string) $filters['q']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['relation'] === 'with_users', fn ($query) => $query->has('user'))
            ->when($filters['relation'] === 'without_users', fn ($query) => $query->doesntHave('user'))
            ->when($filters['relation'] === 'with_orders', fn ($query) => $query->has('orders'))
            ->when($filters['relation'] === 'without_orders', fn ($query) => $query->doesntHave('orders'))
            ->when(! empty($filters['tier']), fn ($query) => $query->where('tier', $filters['tier']))
            ->when($filters['advisor'] === self::WITHOUT_ADVISOR, fn ($query) => $query->whereNull('commercial_advisor_id'))
            ->when(is_numeric($filters['advisor']), fn ($query) => $query->where('commercial_advisor_id', (int) $filters['advisor']))
            ->withCount('orders')
            ->withMax('orders as latest_order_at', 'created_at')
            ->with(['user:id,distributor_id,name,email,email_verified_at', 'commercialAdvisor'])
            ->when($filters['sort'] === 'newest', fn ($query) => $query->latest())
            ->when($filters['sort'] === 'oldest', fn ($query) => $query->oldest())
            ->when($filters['sort'] === 'name_asc', fn ($query) => $query->orderBy('name'))
            ->when($filters['sort'] === 'name_desc', fn ($query) => $query->orderByDesc('name'))
            ->when($filters['sort'] === 'orders_desc', fn ($query) => $query->orderByDesc('orders_count')->orderBy('name'))
            ->orderBy('id')
            ->paginate((int) $filters['per_page'])
            ->withQueryString();

        $request->session()->put(self::LIST_SESSION_KEY, $request->query());

        $activeFiltersCount = collect([
            $filters['q'],
            $filters['status'],
            $filters['relation'],
            $filters['tier'],
            $filters['advisor'],
            $filters['sort'] !== 'newest' ? $filters['sort'] : null,
        ])->filter(fn ($value) => filled($value))->count();

        return view('admin.distributors.index', [
            'distributors' => $distributors,
            'filters' => $filters,
            'statusOptions' => $statusOptions,
            'relationOptions' => $relationOptions,
            'tierOptions' => $tierOptions,
            'advisors' => $advisors,
            'sortOptions' => $sortOptions,
            'perPageOptions' => $perPageOptions,
            'tabs' => $this->indexTabs($filters),
            'identityRequests' => CompanyIdentityRequest::query()->pending()->oldest('id')->get(),
            'activeFiltersCount' => $activeFiltersCount,
        ]);
    }

    /**
     * The counts are always of every company, whatever the search or the open tab.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, array{filters: array<string, string>, count: int, current: bool}>
     */
    private function indexTabs(array $filters): array
    {
        $groups = Distributor::query()->toBase()
            ->selectRaw('status, tier, case when commercial_advisor_id is null then 1 else 0 end as without_advisor, count(*) as total')
            ->groupByRaw('status, tier, case when commercial_advisor_id is null then 1 else 0 end')
            ->get();

        $applied = array_filter(Arr::only($filters, ['status', 'tier', 'advisor', 'relation']));
        ksort($applied);

        return collect(self::INDEX_TABS)->map(function (array $tab) use ($groups, $applied): array {
            $matches = $groups
                ->when(isset($tab['status']), fn ($rows) => $rows->where('status', $tab['status'] ?? null))
                ->when(isset($tab['tier']), fn ($rows) => $rows->where('tier', $tab['tier'] ?? null))
                ->when(isset($tab['advisor']), fn ($rows) => $rows->where('without_advisor', 1));
            ksort($tab);

            return ['filters' => $tab, 'count' => (int) $matches->sum('total'), 'current' => $tab === $applied];
        })->all();
    }

    public function create(): View
    {
        $this->authorize('create', Distributor::class);

        return view('admin.distributors.form', [
            'distributor' => new Distributor,
            'advisors' => $this->selectableAdvisors(),
            'listUrl' => $this->listUrl(),
            'invitationDays' => AccountInvitationService::daysValid(),
        ]);
    }

    /**
     * Crear distribuidor.
     *
     * Con send_invitation crea tambien la cuenta del contacto y le envia el enlace para su contrasena.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @response 302 {"redirect":"admin.distributors.edit"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function store(StoreDistributorRequest $request, AccountInvitationService $invitations): RedirectResponse
    {
        $this->authorize('create', Distributor::class);
        $data = $request->safe()->except('send_invitation');

        [$distributor, $account] = DB::transaction(function () use ($data, $request, $invitations): array {
            $distributor = Distributor::create(['status' => DistributorStatus::Active, ...$data]);

            return [$distributor, $request->boolean('send_invitation') ? $invitations->createAccount($distributor) : null];
        });

        $redirect = redirect()->route('admin.distributors.edit', $distributor);

        return $account === null
            ? $redirect->with('status', 'Empresa creada. Todavía no tiene cuenta de acceso.')
            : $this->withInvitationResult($redirect, $invitations->send($account), $account, 'Empresa creada. ');
    }

    public function edit(Distributor $distributor, AccountInvitationService $invitations): View
    {
        $this->authorize('update', $distributor);
        $distributor->load(['user', 'commercialAdvisor']);
        $account = $distributor->user;

        return view('admin.distributors.form', [
            'distributor' => $distributor,
            'identityRequest' => $distributor->identityRequests()->pending()->latest('id')->first(),
            'advisors' => $this->selectableAdvisors($distributor),
            'listUrl' => $this->listUrl(),
            'recentOrders' => $distributor->orders()->latest()->latest('id')->limit(self::RECENT_ORDERS_LIMIT)
                ->get(['id', 'oc_number', 'status', 'quote_expired_at', 'total_amount', 'created_at']),
            'ordersCount' => $distributor->orders()->count(),
            'ordersInProgress' => $distributor->orders()->inProgress()->count(),
            // Orders that are worth money: neither cancelled, rejected, in review nor expired quotes.
            'ordersTotal' => (float) $distributor->orders()
                ->whereIn('status', OrderStatus::commerciallyCounted())
                ->where(fn ($query) => $query->where('status', '!=', OrderStatus::Submitted->value)->orWhereNull('quote_expired_at'))
                ->sum('total_amount'),
            'invitationSentAt' => $account !== null && $account->email_verified_at === null ? $invitations->sentAt($account) : null,
            'invitationDays' => AccountInvitationService::daysValid(),
            'history' => $distributor->history()->latest('id')->limit(self::HISTORY_LIMIT)->get(),
        ]);
    }

    /**
     * Actualizar distribuidor.
     *
     * El estado no se cambia aqui: usa el endpoint de estado.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam distributor integer required ID de distribuidor. Example: 7
     *
     * @response 302 {"redirect":"admin.distributors.edit"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Distribuidor no encontrado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function update(UpdateDistributorRequest $request, Distributor $distributor, DistributorTierService $tierService): RedirectResponse
    {
        $this->authorize('update', $distributor);
        $tier = DistributorTier::tryFrom((string) $request->validated('tier'));

        if ($tier !== null && $tier !== $distributor->tier) {
            $this->authorize('updateTier', $distributor);
        }

        DB::transaction(function () use ($request, $distributor, $tierService, $tier): void {
            $distributor->update($request->safe()->except('tier'));

            if ($tier !== null) {
                /** @var User $admin */
                $admin = $request->user();
                $tierService->changeTier($distributor, $tier, $admin);
            }
        });

        return redirect()->route('admin.distributors.edit', $distributor)->with('status', 'Cambios guardados.');
    }

    /**
     * Invitar al contacto de una empresa.
     *
     * Crea la cuenta si no existe y envia el enlace para que el cliente escriba su contrasena.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam distributor integer required ID de distribuidor. Example: 7
     *
     * @response 302 {"redirect":"admin.distributors.edit"}
     * @response 403 {"message":"No autorizado"}
     */
    public function invite(Distributor $distributor, AccountInvitationService $invitations): RedirectResponse
    {
        $this->authorize('update', $distributor);
        $redirect = redirect()->route('admin.distributors.edit', $distributor);

        if (! $distributor->isActive()) {
            return $redirect->with('error', 'Activa la empresa antes de invitar a su contacto.');
        }

        $account = $distributor->user;

        if ($account?->email_verified_at !== null) {
            return $redirect->with('error', 'El cliente ya usa su cuenta. Si olvidó la contraseña, puede recuperarla desde el inicio de sesión.');
        }

        if ($account !== null && ! $account->is_active) {
            return $redirect->with('error', 'La cuenta está desactivada. Actívala antes de enviar la invitación.');
        }

        try {
            $account ??= $invitations->createAccount($distributor);
        } catch (DomainException $exception) {
            return $redirect->with('error', $exception->getMessage());
        }

        return $this->withInvitationResult($redirect, $invitations->send($account), $account);
    }

    private function withInvitationResult(RedirectResponse $redirect, NoticeResult $result, User $account, string $prefix = ''): RedirectResponse
    {
        return $result === NoticeResult::Sent
            ? $redirect->with('status', "{$prefix}Enviamos la invitación a {$account->email}.")
            : $redirect->with('warning', "{$prefix}La cuenta existe, pero el correo a {$account->email} no salió. Vuelve a enviar la invitación.");
    }

    /**
     * Eliminar distribuidor.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam distributor integer required ID de distribuidor. Example: 7
     *
     * @response 302 {"redirect":"admin.distributors.index|back"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Distribuidor no encontrado"}
     * @response 422 {"message":"No se puede eliminar por usuario o pedidos asociados"}
     */
    public function destroy(Distributor $distributor): RedirectResponse
    {
        $this->authorize('delete', $distributor);

        if ($distributor->user()->exists()) {
            return back()->with('error', 'No se puede eliminar: la empresa tiene una cuenta de acceso. Suspéndela para quitarle el acceso.');
        }

        $ordersCount = $distributor->orders()->count();

        if ($ordersCount > 0) {
            $label = $ordersCount === 1 ? 'pedido asociado' : 'pedidos asociados';

            return back()->with('error', "No se puede eliminar: la empresa tiene {$ordersCount} {$label}. Suspéndela para quitarle el acceso.");
        }

        $distributor->delete();

        return redirect()->route('admin.distributors.index')->with('status', 'Empresa eliminada.');
    }

    /**
     * Cambiar estado de distribuidor.
     *
     * Aprobar, reactivar y rechazar avisan al cliente por correo; suspender no.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam distributor integer required ID de distribuidor. Example: 7
     *
     * @bodyParam status string required active, rejected o suspended. Example: active
     * @bodyParam commercial_advisor_id integer Asesor, al aprobar. Example: 1
     * @bodyParam rejection_reason string Motivo que recibe el cliente. Obligatorio al rechazar. Example: Falta el RUT
     * @bodyParam suspension_note string Motivo interno de la suspension. Example: Cartera vencida
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Estado invalido"}
     */
    public function setStatus(Request $request, Distributor $distributor, DistributorStatusService $statusService): RedirectResponse
    {
        $this->authorize('update', $distributor);

        $payload = $request->validate([
            'status' => ['required', 'string', Rule::enum(DistributorStatus::class)],
            // Approving a request chooses the advisor in the same step.
            'commercial_advisor_id' => ['sometimes', 'required', 'integer', Rule::exists('commercial_advisors', 'id')->where('is_active', true)],
            'rejection_reason' => ['nullable', 'required_if:status,'.DistributorStatus::Rejected->value, 'string', 'max:500'],
            'suspension_note' => ['nullable', 'string', 'max:500'],
        ], [
            'commercial_advisor_id.*' => 'Elige el asesor que atenderá a esta empresa.',
            'rejection_reason.required_if' => 'Escribe el motivo: el cliente lo recibirá por correo.',
        ]);

        $status = DistributorStatus::from($payload['status']);

        try {
            $notice = $statusService->change($distributor, $status, $payload['commercial_advisor_id'] ?? null, match ($status) {
                DistributorStatus::Rejected => $payload['rejection_reason'],
                DistributorStatus::Suspended => $payload['suspension_note'] ?? null,
                default => null,
            });
        } catch (DomainException $exception) {
            return redirect()
                ->route('admin.distributors.edit', $distributor)
                ->withErrors([$status === DistributorStatus::Active ? 'commercial_advisor_id' : 'status' => $exception->getMessage()]);
        }

        $message = match ($status) {
            DistributorStatus::Active => 'Empresa activa.',
            DistributorStatus::Rejected => 'Solicitud rechazada.',
            default => 'Empresa suspendida.',
        };

        return match ($notice) {
            NoticeResult::Sent => back()->with('status', "{$message} Le avisamos al cliente por correo."),
            NoticeResult::NoAccount => back()->with('status', "{$message} No tiene una cuenta activa, así que nadie recibió correo."),
            NoticeResult::Failed => back()->with('warning', "{$message} El correo al cliente no salió: avísale tú."),
            NoticeResult::NotNeeded => back()->with('status', $message),
        };
    }

    /**
     * Cambiar nivel comercial (tier) de distribuidor.
     *
     * Asignación manual por un administrador. No existe asignación automática.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam distributor integer required ID de distribuidor. Example: 7
     *
     * @bodyParam tier string required Nuevo nivel comercial. Example: oro
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Nivel invalido"}
     */
    public function updateTier(
        UpdateDistributorTierRequest $request,
        Distributor $distributor,
        DistributorTierService $tierService,
    ): RedirectResponse {
        $this->authorize('updateTier', $distributor);

        /** @var User $admin */
        $admin = $request->user();
        $tier = DistributorTier::from($request->validated('tier'));
        $previousTier = $distributor->tier;

        $tierService->changeTier($distributor, $tier, $admin);

        if ($previousTier === $tier) {
            return back()->with('status', "La empresa ya estaba en {$tier->label()}.");
        }

        return back()->with('status', "Nivel comercial actualizado a {$tier->label()}.");
    }

    /**
     * Asignar un asesor comercial a varias empresas.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @bodyParam distributor_ids integer[] required Empresas seleccionadas. Example: [7, 9]
     * @bodyParam assign_advisor_id integer required Asesor activo. Example: 1
     *
     * @response 200 {"message":"Asignada a Ana"}
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Seleccion invalida"}
     */
    public function assignAdvisor(AssignAdvisorRequest $request): JsonResponse|RedirectResponse
    {
        $advisor = CommercialAdvisor::query()->findOrFail($request->integer('assign_advisor_id'));
        $distributors = Distributor::query()->whereKey($request->validated('distributor_ids'))->get();
        $distributors->each(fn (Distributor $distributor) => $this->authorize('update', $distributor));

        DB::transaction(function () use ($distributors, $advisor): void {
            $distributors->each(fn (Distributor $distributor) => $distributor->update(['commercial_advisor_id' => $advisor->id]));
        });

        // Changed in the row of the list.
        if ($request->expectsJson()) {
            return response()->json(['message' => "Asignada a {$advisor->name}"]);
        }

        $count = $distributors->count();

        return back()->with('status', $count === 1
            ? "1 empresa asignada a {$advisor->name}."
            : "{$count} empresas asignadas a {$advisor->name}.");
    }

    /**
     * Active advisors, plus the current one when it was deactivated.
     *
     * @return EloquentCollection<int, CommercialAdvisor>
     */
    private function selectableAdvisors(?Distributor $distributor = null): EloquentCollection
    {
        return CommercialAdvisor::query()
            ->where('is_active', true)
            ->when($distributor?->commercial_advisor_id, fn ($query, int $id) => $query->orWhere('id', $id))
            ->orderBy('name')
            ->get();
    }

    private function listUrl(): string
    {
        return route('admin.distributors.index', (array) session(self::LIST_SESSION_KEY, []));
    }

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return collect(DistributorStatus::cases())
            ->mapWithKeys(fn (DistributorStatus $status) => [$status->value => $status->label()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function tierLabels(): array
    {
        return collect(DistributorTier::cases())
            ->mapWithKeys(fn (DistributorTier $tier) => [$tier->value => $tier->label()])
            ->all();
    }
}
