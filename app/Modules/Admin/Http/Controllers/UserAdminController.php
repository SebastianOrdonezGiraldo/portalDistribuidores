<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Http\Requests\StoreUserRequest;
use App\Modules\Admin\Http\Requests\UpdateUserRequest;
use App\Modules\AuthAccess\Enums\NoticeResult;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\AuthAccess\Queries\AccessAccountSearch;
use App\Modules\AuthAccess\Services\AccessAccountService;
use App\Modules\AuthAccess\Services\AccountInvitationService;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\UserRole;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserAdminController extends Controller
{
    private const LIST_SESSION_KEY = 'admin.users.list_query';

    private const PER_PAGE = 30;

    /** Filters of each tab of the list. */
    private const INDEX_TABS = [
        'all' => [],
        'admins' => ['role' => 'admin'],
        'clients' => ['role' => 'distributor'],
        'unconfirmed' => ['state' => 'unconfirmed'],
        'inactive' => ['state' => 'inactive'],
    ];

    public function __construct(
        private readonly AccessAccountService $accounts,
        private readonly AccountInvitationService $invitations,
    ) {}

    /**
     * Listar cuentas de acceso.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @queryParam q string Nombre, correo o empresa. Example: ana
     * @queryParam role string admin o distributor. Example: admin
     * @queryParam state string unconfirmed (activas con el correo sin confirmar) o inactive. Example: inactive
     * @queryParam sort string newest, oldest, name o last_login. Example: newest
     *
     * @response 200 {"content":"Vista HTML de usuarios"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Filtros invalidos"}
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $filters = array_merge(['q' => null, 'role' => null, 'state' => null, 'sort' => 'newest'], array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'string', Rule::enum(UserRole::class)],
            'state' => ['nullable', 'string', Rule::in(['unconfirmed', 'inactive'])],
            'sort' => ['nullable', 'string', Rule::in(['newest', 'oldest', 'name', 'last_login'])],
        ]), 'filled'));

        $users = User::query()
            ->with('distributor')
            ->withCount('orders')
            ->when($filters['q'], fn ($query, string $term) => AccessAccountSearch::apply($query, $term))
            ->when($filters['role'], fn ($query, string $role) => $query->where('role', $role))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($filters['state'] === 'unconfirmed', fn ($query) => $query->where('is_active', true)->whereNull('email_verified_at'))
            ->when($filters['sort'] === 'newest', fn ($query) => $query->latest())
            ->when($filters['sort'] === 'oldest', fn ($query) => $query->oldest())
            ->when($filters['sort'] === 'name', fn ($query) => $query->orderByRaw('lower(name)'))
            ->when($filters['sort'] === 'last_login', fn ($query) => $query->orderByRaw('last_login_at is null, last_login_at desc'))
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $request->session()->put(self::LIST_SESSION_KEY, $request->query());

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $filters,
            'tabs' => $this->indexTabs($filters),
            'invitationDates' => $this->invitations->sentDates(array_values($users->getCollection()->whereNull('email_verified_at')->pluck('email')->all())),
        ]);
    }

    /**
     * The counts are always of every account, whatever the search or the open tab.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, array{filters: array<string, string>, count: int, current: bool}>
     */
    private function indexTabs(array $filters): array
    {
        $state = 'case when not is_active then \'inactive\' when email_verified_at is null then \'unconfirmed\' else \'ready\' end';
        $groups = User::query()->toBase()->selectRaw("role, {$state} as state, count(*) as total")->groupByRaw("role, {$state}")->get();
        $applied = array_filter(Arr::only($filters, ['role', 'state']));

        return collect(self::INDEX_TABS)->map(function (array $tab) use ($groups, $applied): array {
            $matches = $groups;

            foreach ($tab as $column => $value) {
                $matches = $matches->where($column, $value);
            }

            return ['filters' => $tab, 'count' => (int) $matches->sum('total'), 'current' => $tab === $applied];
        })->all();
    }

    public function create(Request $request): View
    {
        $this->authorize('create', User::class);

        $companies = $this->companiesWithoutAccount();
        $role = $request->query('role') === UserRole::Admin->value ? UserRole::Admin : UserRole::Distributor;

        return view('admin.users.form', [
            'user' => new User(['role' => $role]),
            'companies' => $companies,
            'companyId' => $role === UserRole::Distributor ? $companies->find($request->integer('distributor_id'))?->id : null,
            'listUrl' => $this->listUrl(),
            'invitationDays' => AccountInvitationService::daysValid(),
        ]);
    }

    /**
     * Crear cuenta de acceso.
     *
     * Envia una invitacion para que la persona escriba su propia contrasena.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @response 302 {"redirect":"admin.users.edit"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $data = $request->account();
        $user = $this->invitations->open($data['name'], $data['email'], $data['role'], $data['distributor_id']);
        $redirect = redirect()->route('admin.users.edit', $user);

        return $this->invitations->send($user) === NoticeResult::Sent
            ? $redirect->with('status', "Cuenta creada. Enviamos la invitación a {$user->email}.")
            : $redirect->with('warning', "La cuenta quedó creada, pero el correo a {$user->email} no salió. Vuelve a enviar la invitación.");
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return view('admin.users.form', [
            'user' => $user->loadCount('orders')->load('distributor'),
            'companies' => $this->companiesWithoutAccount()->when($user->distributor, fn ($companies, Distributor $company) => $companies->prepend($company)),
            'companyId' => $user->distributor_id,
            'listUrl' => $this->listUrl(),
            'invitationDays' => AccountInvitationService::daysValid(),
            'invitationSentAt' => $user->email_verified_at === null ? $this->invitations->sentAt($user) : null,
        ]);
    }

    /**
     * Actualizar cuenta de acceso.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam user integer required ID de usuario. Example: 12
     *
     * @response 302 {"redirect":"admin.users.edit"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Usuario no encontrado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        try {
            $this->accounts->update($user, $request->account(), $this->admin($request));
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['role' => $exception->getMessage()]);
        }

        return redirect()->route('admin.users.edit', $user)->with('status', 'Cambios guardados.');
    }

    /**
     * Desactivar o reactivar una cuenta.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam user integer required ID de usuario. Example: 12
     *
     * @bodyParam is_active boolean required Si la persona puede entrar. Example: false
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     */
    public function setAccess(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $request->validate(['is_active' => ['required', 'boolean']]);

        if ($request->boolean('is_active')) {
            $this->accounts->reactivate($user);

            return $user->isDistributor() && $user->distributor?->isActive() === false
                ? back()->with('warning', "Cuenta reactivada, pero {$user->name} no podrá entrar hasta que su empresa esté activa.")
                : back()->with('status', "{$user->name} puede entrar de nuevo.");
        }

        try {
            $this->accounts->deactivate($user, $this->admin($request));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', "{$user->name} ya no puede entrar al portal.");
    }

    /**
     * Enviar la invitacion o el enlace para cambiar la contrasena.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam user integer required ID de usuario. Example: 12
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     */
    public function sendLink(User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        try {
            $result = $this->accounts->sendLink($user);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if ($result !== NoticeResult::Sent) {
            return back()->with('error', "El correo a {$user->email} no salió. Inténtalo de nuevo en unos minutos.");
        }

        return back()->with('status', $user->email_verified_at === null
            ? "Enviamos la invitación a {$user->email}."
            : "Enviamos a {$user->email} el enlace para cambiar su contraseña.");
    }

    /**
     * Eliminar cuenta de acceso.
     *
     * Solo cuentas sin pedidos: las demas se desactivan.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam user integer required ID de usuario. Example: 12
     *
     * @response 302 {"redirect":"admin.users.index|back"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Usuario no encontrado"}
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        try {
            $this->accounts->delete($user, $this->admin($request));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->to($this->listUrl())->with('status', 'Cuenta eliminada.');
    }

    private function admin(Request $request): User
    {
        /** @var User $admin */
        $admin = $request->user();

        return $admin;
    }

    /** @return Collection<int, Distributor> */
    private function companiesWithoutAccount(): Collection
    {
        return Distributor::query()
            ->where('status', DistributorStatus::Active->value)
            ->doesntHave('user')
            ->orderBy('name')
            ->get(['id', 'name', 'contact_name', 'contact_email']);
    }

    /** The list as the admin left it: search, tab and page. */
    private function listUrl(): string
    {
        return route('admin.users.index', (array) session(self::LIST_SESSION_KEY, []));
    }
}
