<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\Http\Requests\UpdateTierTextsRequest;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Support\TierTexts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Texts Gold customers read above the catalog and in "Ver mis beneficios". */
class TierTextsAdminController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.gold-texts', [
            'tier' => DistributorTier::Gold,
            'lastChange' => DB::table('tier_texts')
                ->leftJoin('users', 'users.id', '=', 'tier_texts.updated_by_id')
                ->where('tier_texts.tier', DistributorTier::Gold->value)
                ->first(['tier_texts.updated_at', 'users.name as user_name']),
        ]);
    }

    public function update(UpdateTierTextsRequest $request, TierTexts $tierTexts): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $tierTexts->save(DistributorTier::Gold, $request->texts(), $actor);

        return redirect()
            ->route('admin.settings.commerce.texts.edit')
            ->with('status', 'Textos guardados. Los clientes Oro ya los ven.');
    }
}
