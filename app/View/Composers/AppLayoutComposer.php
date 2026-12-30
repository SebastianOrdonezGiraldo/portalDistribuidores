<?php

namespace App\View\Composers;

use App\Modules\Admin\Services\PendingTasksService;
use App\Modules\Categories\Queries\CategoryTreeQuery;
use App\Modules\Orders\Pricing\DistributorTierResolver;
use App\Modules\Orders\Services\AdvisorProvider;
use App\Modules\Orders\Services\Cart\CartService;
use Illuminate\View\View;

/**
 * Shared data for layouts.app: cart count, footer categories,
 * admin pending tasks, tier, advisor and support contact.
 */
class AppLayoutComposer
{
    public function compose(View $view): void
    {
        $count = app(CartService::class)->sessionCount();
        $pendingTasks = app(PendingTasksService::class);
        $adminPendingTasks = auth()->user()?->isAdmin() ? $pendingTasks->all() : [];

        $view->with([
            'navCartCount' => $count,
            'cartCount' => $count,
            'footerTopCategories' => CategoryTreeQuery::flatten(app(CategoryTreeQuery::class)->execute())
                ->sortByDesc('products_count')
                ->take(4),
            'adminPendingTasks' => $adminPendingTasks,
            'adminPendingCount' => $pendingTasks->badgeCount($adminPendingTasks),
            'distributorTier' => app(DistributorTierResolver::class)->resolve(auth()->user()),
            'currentAdvisor' => app(AdvisorProvider::class)->forUser(auth()->user()),
            ...SupportContactData::forView(),
        ]);
    }
}
