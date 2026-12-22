<?php

namespace App\Modules\Company\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Company\Services\CompanyHomeService;
use App\Modules\Orders\Services\Cart\CartService;
use Illuminate\View\View;

class CompanyDashboardController extends Controller
{
    /**
     * Ver inicio de empresa.
     *
     * @group Empresa
     *
     * @authenticated
     *
     * @response 200 {"content":"Vista HTML con pendientes, pedidos recientes y productos habituales"}
     * @response 403 {"message":"Rol no autorizado"}
     */
    public function __invoke(CompanyHomeService $home, CartService $cartService): View
    {
        /** @var User $user */
        $user = auth()->user();
        $distributorId = (int) $user->distributor_id;

        return view('empresa.dashboard', [
            'month' => $home->currentMonth($distributorId),
            'receiptsDue' => $home->receiptsDue($distributorId),
            'rejectedQuotes' => $home->rejectedQuotes($distributorId),
            'cartUnits' => $cartService->count(),
            'cartTotal' => $cartService->total(),
            'recentOrders' => $home->recentOrders($distributorId),
            'usualProducts' => $home->usualProducts($distributorId),
        ]);
    }
}
