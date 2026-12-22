<?php

namespace App\Modules\Company\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Company\Http\Requests\StoreCompanyIdentityRequest;
use App\Modules\Company\Http\Requests\UpdateCompanyProfileRequest;
use App\Modules\Company\Services\CompanyIdentityService;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompanyProfileController extends Controller
{
    /**
     * Ver perfil de empresa.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @response 200 {"content":"Vista HTML de perfil de empresa"}
     * @response 403 {"message":"No autorizado"}
     */
    public function edit(): View
    {
        /** @var User $user */
        $user = auth()->user();

        $this->authorize('editCompany', Distributor::class);

        $distributor = $user->distributor;

        return view('empresa.profile.edit', [
            'distributor' => $distributor,
            'identityRequest' => $distributor->identityRequests()->latest('id')->first(),
            'orderBranch' => $distributor->branches()->where('is_default', true)->first(),
            'departments' => config('locations.colombia_departments', []),
        ]);
    }

    /**
     * Actualizar perfil de empresa.
     *
     * La razon social y el NIT no se cambian aqui: se piden con una solicitud.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @bodyParam address string required Direccion. Example: Calle 100 # 10-20
     * @bodyParam city string required Ciudad. Example: Bogota
     * @bodyParam department string required Departamento configurado. Example: Cundinamarca
     * @bodyParam phone string required Telefono. Example: 3001234567
     * @bodyParam contact_email string required Correo de contacto. Example: compras@example.com
     * @bodyParam contact_name string required Nombre de contacto. Example: Ana Perez
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function update(UpdateCompanyProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $this->authorize('editCompany', Distributor::class);

        $user->distributor->update($request->validated());

        return back()->with('status', 'Datos de empresa actualizados correctamente.');
    }

    /**
     * Pedir cambio de razon social o NIT.
     *
     * Queda pendiente hasta que un administrador lo apruebe.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @response 302 {"redirect":"empresa.profile.edit"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function requestIdentityChange(
        StoreCompanyIdentityRequest $request,
        CompanyIdentityService $identityService,
    ): RedirectResponse {
        $this->authorize('editCompany', Distributor::class);

        /** @var User $user */
        $user = $request->user();

        try {
            $identityService->request(
                $user->distributor,
                $user,
                $request->validated('requested_name'),
                $request->validated('requested_nit'),
                $request->validated('reason'),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['requested_name' => $exception->getMessage()], 'identity');
        }

        return redirect()->route('empresa.profile.edit')
            ->with('status', 'Solicitud enviada. Te avisaremos por correo cuando la revisen.');
    }
}
