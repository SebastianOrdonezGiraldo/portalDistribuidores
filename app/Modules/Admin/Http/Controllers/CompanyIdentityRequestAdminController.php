<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Company\Models\CompanyIdentityRequest;
use App\Modules\Company\Services\CompanyIdentityService;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanyIdentityRequestAdminController extends Controller
{
    /**
     * Aprobar cambio de razon social o NIT.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @response 302 {"redirect":"admin.distributors.edit"}
     */
    public function approve(Request $request, CompanyIdentityRequest $identityRequest, CompanyIdentityService $identityService): RedirectResponse
    {
        $this->authorize('update', $identityRequest->distributor);

        /** @var User $admin */
        $admin = $request->user();

        try {
            $identityService->approve($identityRequest, $admin);
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return redirect()->route('admin.distributors.edit', $identityRequest->distributor_id)
            ->with('status', 'Cambio aprobado. Le avisaremos al cliente por correo.');
    }

    /**
     * Rechazar cambio de razon social o NIT.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @bodyParam review_note string required Motivo. Example: Falta el RUT actualizado.
     *
     * @response 302 {"redirect":"admin.distributors.edit"}
     */
    public function reject(Request $request, CompanyIdentityRequest $identityRequest, CompanyIdentityService $identityService): RedirectResponse
    {
        $this->authorize('update', $identityRequest->distributor);

        $payload = $request->validate(
            ['review_note' => ['required', 'string', 'max:500']],
            ['review_note.required' => 'Escribe el motivo: el cliente lo recibirá por correo.'],
        );

        /** @var User $admin */
        $admin = $request->user();

        try {
            $identityService->reject($identityRequest, $admin, $payload['review_note']);
        } catch (DomainException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return redirect()->route('admin.distributors.edit', $identityRequest->distributor_id)
            ->with('status', 'Solicitud rechazada. Le avisaremos al cliente por correo.');
    }
}
