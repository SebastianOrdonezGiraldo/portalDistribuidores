<?php

namespace App\Modules\Company\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Company\Http\Requests\StoreCompanyBranchRequest;
use App\Modules\Company\Http\Requests\UpdateCompanyBranchRequest;
use App\Modules\Company\Models\CompanyBranch;
use App\Modules\Company\Services\CompanyBranchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompanyBranchController extends Controller
{
    public function __construct(private readonly CompanyBranchService $branches) {}

    /**
     * Listar sucursales de empresa.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @response 200 {"content":"Vista HTML de sucursales"}
     * @response 403 {"message":"No autorizado"}
     */
    public function index(): View
    {
        $this->authorize('manageBranches');

        /** @var User $user */
        $user = auth()->user();

        $branches = CompanyBranch::query()
            ->where('distributor_id', $user->distributor_id)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('empresa.branches.index', [
            'branches' => $branches,
            'distributor' => $user->distributor,
        ]);
    }

    public function create(): View
    {
        $this->authorize('manageBranches');

        /** @var User $user */
        $user = auth()->user();

        return view('empresa.branches.form', [
            // The first one is suggested as default; the client can untick it.
            'branch' => new CompanyBranch(['is_default' => ! $user->distributor->branches()->exists()]),
            'distributor' => $user->distributor,
            'departments' => config('locations.colombia_departments', []),
        ]);
    }

    /**
     * Crear sucursal.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @bodyParam name string required Nombre de sucursal. Example: Sede Norte
     * @bodyParam address string required Direccion. Example: Calle 100 # 10-20
     * @bodyParam city string required Ciudad. Example: Bogota
     * @bodyParam department string required Departamento configurado. Example: Cundinamarca
     * @bodyParam contact_name string Quien recibe. Example: Pedro Ruiz
     * @bodyParam phone string Telefono de quien recibe. Example: 3001234567
     * @bodyParam is_default boolean Marca como predeterminada. Example: true
     *
     * @response 302 {"redirect":"empresa.branches.index"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function store(StoreCompanyBranchRequest $request): RedirectResponse
    {
        $this->authorize('manageBranches');

        /** @var User $user */
        $user = auth()->user();

        $this->branches->create($user->distributor, $request->validated());

        return redirect()->route('empresa.branches.index')
            ->with('status', 'Sucursal creada correctamente.');
    }

    public function edit(CompanyBranch $branch): View
    {
        $this->authorize('manageBranches');
        $this->authorizeBranchBelongsToCompany($branch);

        return view('empresa.branches.form', [
            'branch' => $branch,
            'distributor' => $branch->distributor,
            'departments' => config('locations.colombia_departments', []),
        ]);
    }

    /**
     * Actualizar sucursal.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @urlParam branch integer required ID de sucursal propia. Example: 5
     *
     * @bodyParam name string required Nombre de sucursal. Example: Sede Norte
     * @bodyParam address string required Direccion. Example: Calle 100 # 10-20
     * @bodyParam city string required Ciudad. Example: Bogota
     * @bodyParam department string required Departamento configurado. Example: Cundinamarca
     * @bodyParam contact_name string Quien recibe. Example: Pedro Ruiz
     * @bodyParam phone string Telefono de quien recibe. Example: 3001234567
     * @bodyParam is_default boolean Marca como predeterminada. Example: true
     *
     * @response 302 {"redirect":"empresa.branches.index"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Sucursal no encontrada"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function update(UpdateCompanyBranchRequest $request, CompanyBranch $branch): RedirectResponse
    {
        $this->authorize('manageBranches');
        $this->authorizeBranchBelongsToCompany($branch);

        $this->branches->update($branch, $request->validated());

        return redirect()->route('empresa.branches.index')
            ->with('status', 'Sucursal actualizada correctamente.');
    }

    /**
     * Eliminar sucursal.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @urlParam branch integer required ID de sucursal propia. Example: 5
     *
     * @response 302 {"redirect":"empresa.branches.index"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Sucursal no encontrada"}
     */
    public function destroy(CompanyBranch $branch): RedirectResponse
    {
        $this->authorize('manageBranches');
        $this->authorizeBranchBelongsToCompany($branch);

        $name = $branch->name;
        $wasDefault = $branch->is_default;
        $branch->delete();

        return redirect()->route('empresa.branches.index')
            ->with('status', "Sucursal \"{$name}\" eliminada.".($wasDefault ? ' Tus pedidos usarán la dirección de tu empresa.' : ''));
    }

    /**
     * Definir sucursal predeterminada.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @urlParam branch integer required ID de sucursal propia. Example: 5
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Sucursal no encontrada"}
     */
    public function setDefault(CompanyBranch $branch): RedirectResponse
    {
        $this->authorize('manageBranches');
        $this->authorizeBranchBelongsToCompany($branch);

        $this->branches->update($branch, ['is_default' => true]);

        return back()->with('status', "\"{$branch->name}\" es ahora la dirección de tus pedidos.");
    }

    private function authorizeBranchBelongsToCompany(CompanyBranch $branch): void
    {
        /** @var User $user */
        $user = auth()->user();

        abort_unless(
            (int) $branch->distributor_id === (int) $user->distributor_id,
            403,
            'No tienes acceso a esta sucursal.'
        );
    }
}
