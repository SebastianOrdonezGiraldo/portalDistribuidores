<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Requests\SaveCommercialAdvisorRequest;
use App\Modules\Orders\Models\CommercialAdvisor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommercialAdvisorAdminController extends Controller
{
    public function store(SaveCommercialAdvisorRequest $request): RedirectResponse
    {
        $advisor = CommercialAdvisor::query()->create($request->validated());

        return $this->backToSettings("Asesor {$advisor->name} creado.");
    }

    public function update(SaveCommercialAdvisorRequest $request, CommercialAdvisor $advisor): RedirectResponse
    {
        $advisor->update($request->validated());

        return $this->backToSettings("Asesor {$advisor->name} actualizado.");
    }

    public function setActive(Request $request, CommercialAdvisor $advisor): RedirectResponse
    {
        $active = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $clients = $active ? 0 : $advisor->activeDistributors()->count();

        if ($clients > 0) {
            $label = $clients === 1 ? 'cliente activo' : 'clientes activos';

            return redirect()
                ->route('admin.distributors.index', ['advisor' => $advisor->id])
                ->with('error', "{$advisor->name} tiene {$clients} {$label}. Reasígnalos antes de desactivarlo.");
        }

        $advisor->update(['is_active' => $active]);

        return $this->backToSettings("Asesor {$advisor->name} ".($active ? 'activado.' : 'desactivado.'));
    }

    private function backToSettings(string $status): RedirectResponse
    {
        return redirect()
            ->to(route('admin.settings.commerce.edit').'#asesores')
            ->with('status', $status);
    }
}
