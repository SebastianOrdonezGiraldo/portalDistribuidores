<?php

use App\Modules\Admin\Http\Controllers\CatalogBannerAdminController;
use App\Modules\Admin\Http\Controllers\CategoryAdminController;
use App\Modules\Admin\Http\Controllers\CommerceSettingsAdminController;
use App\Modules\Admin\Http\Controllers\CommercialAdvisorAdminController;
use App\Modules\Admin\Http\Controllers\CompanyIdentityRequestAdminController;
use App\Modules\Admin\Http\Controllers\DashboardController;
use App\Modules\Admin\Http\Controllers\DistributorAdminController;
use App\Modules\Admin\Http\Controllers\OrderAdminController;
use App\Modules\Admin\Http\Controllers\ProductAdminController;
use App\Modules\Admin\Http\Controllers\ProductImportController;
use App\Modules\Admin\Http\Controllers\ProductMediaController;
use App\Modules\Admin\Http\Controllers\TierTextsAdminController;
use App\Modules\Admin\Http\Controllers\UserAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('stock/sync', [DashboardController::class, 'syncStock'])->name('contapyme.sync');

        Route::patch('categories/{category}/status', [CategoryAdminController::class, 'setStatus'])->name('categories.status');
        Route::patch('categories/{category}/move', [CategoryAdminController::class, 'move'])->name('categories.move');
        Route::resource('categories', CategoryAdminController::class)->except('show');

        Route::get('catalog-banners', [CatalogBannerAdminController::class, 'index'])->name('catalog-banners.index');
        Route::post('catalog-banners', [CatalogBannerAdminController::class, 'store'])->name('catalog-banners.store');
        Route::delete('catalog-banners/{catalogBanner}', [CatalogBannerAdminController::class, 'destroy'])->name('catalog-banners.destroy');

        Route::get('products/check-sku', [ProductAdminController::class, 'checkSku'])
            ->middleware(['throttle:api-endpoints', 'suspicious_automation'])
            ->name('products.check-sku');
        Route::get('products/import/template', [ProductImportController::class, 'downloadTemplate'])->name('products.import.template');
        Route::get('products/import', [ProductImportController::class, 'create'])->name('products.import.create');
        Route::post('products/import', [ProductImportController::class, 'store'])->name('products.import');
        Route::get('products/import/{token}', [ProductImportController::class, 'review'])->whereUuid('token')->name('products.import.review');
        Route::post('products/import/{token}', [ProductImportController::class, 'apply'])->whereUuid('token')->name('products.import.apply');
        Route::post('products/bulk-action', [ProductAdminController::class, 'bulkAction'])->name('products.bulk-action');
        Route::get('products/inventory/pdf', [ProductAdminController::class, 'downloadInventoryPdf'])->name('products.inventory.pdf');
        Route::patch('products/{product}/status', [ProductAdminController::class, 'setStatus'])->name('products.status');
        Route::patch('products/{product}/prices', [ProductAdminController::class, 'setPrices'])->name('products.prices');
        Route::patch('products/{product}/stock', [ProductAdminController::class, 'setStock'])->name('products.stock');
        Route::patch('products/{product}/variants/stock', [ProductAdminController::class, 'setVariantStocks'])->name('products.variants.stock');
        Route::post('products/{product}/duplicate', [ProductAdminController::class, 'duplicate'])->name('products.duplicate');
        Route::get('products/{product}/documents/{document}/download', [ProductMediaController::class, 'downloadDocument'])->name('products.documents.download');
        Route::delete('products/{product}/photos/{photo}', [ProductMediaController::class, 'destroyPhoto'])->name('products.photos.destroy');
        Route::delete('products/{product}/documents/{document}', [ProductMediaController::class, 'destroyDocument'])->name('products.documents.destroy');
        Route::delete('products/{product}/videos/{video}', [ProductMediaController::class, 'destroyVideo'])->name('products.videos.destroy');
        Route::resource('products', ProductAdminController::class)->except('show');

        Route::patch('distributors/{distributor}/status', [DistributorAdminController::class, 'setStatus'])->name('distributors.status');
        Route::patch('distributors/{distributor}/tier', [DistributorAdminController::class, 'updateTier'])->name('distributors.tier.update');
        Route::patch('distributors/bulk/advisor', [DistributorAdminController::class, 'assignAdvisor'])->name('distributors.advisor.assign');
        Route::post('distributors/{distributor}/invitation', [DistributorAdminController::class, 'invite'])->middleware('throttle:20,1')->name('distributors.invitation');
        Route::post('distributors/identity-requests/{identityRequest}/approve', [CompanyIdentityRequestAdminController::class, 'approve'])->name('distributors.identity-requests.approve');
        Route::post('distributors/identity-requests/{identityRequest}/reject', [CompanyIdentityRequestAdminController::class, 'reject'])->name('distributors.identity-requests.reject');
        Route::resource('distributors', DistributorAdminController::class)->except('show');
        Route::patch('users/{user}/access', [UserAdminController::class, 'setAccess'])->name('users.access');
        Route::post('users/{user}/link', [UserAdminController::class, 'sendLink'])->middleware('throttle:20,1')->name('users.link');
        Route::resource('users', UserAdminController::class)->except('show');

        Route::get('settings/commerce', [CommerceSettingsAdminController::class, 'edit'])->name('settings.commerce.edit');
        Route::patch('settings/commerce', [CommerceSettingsAdminController::class, 'update'])->name('settings.commerce.update');
        Route::get('settings/commerce/gold-texts', [TierTextsAdminController::class, 'edit'])->name('settings.commerce.texts.edit');
        Route::patch('settings/commerce/gold-texts', [TierTextsAdminController::class, 'update'])->name('settings.commerce.texts.update');
        Route::get('settings/commerce/advisors', [CommercialAdvisorAdminController::class, 'index'])->name('settings.commerce.advisors.index');
        Route::post('settings/commerce/advisors', [CommercialAdvisorAdminController::class, 'store'])->name('settings.commerce.advisors.store');
        Route::patch('settings/commerce/advisors/{advisor}', [CommercialAdvisorAdminController::class, 'update'])->name('settings.commerce.advisors.update');
        Route::patch('settings/commerce/advisors/{advisor}/active', [CommercialAdvisorAdminController::class, 'setActive'])->name('settings.commerce.advisors.active');

        Route::get('orders', [OrderAdminController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}/edit', [OrderAdminController::class, 'edit'])->name('orders.edit');
        Route::put('orders/{order}', [OrderAdminController::class, 'update'])->name('orders.update');
        Route::get('orders/{order}', [OrderAdminController::class, 'show'])->name('orders.show');
        Route::patch('orders/{order}/status', [OrderAdminController::class, 'updateStatus'])->name('orders.status');
        Route::patch('orders/{order}/shipping', [OrderAdminController::class, 'updateShipping'])->name('orders.shipping');
        Route::post('orders/{order}/reactivate', [OrderAdminController::class, 'reactivateQuote'])->name('orders.reactivate');
        Route::post('orders/{order}/payment/validate', [OrderAdminController::class, 'validatePayment'])->name('orders.payment.validate');
        Route::post('orders/{order}/payment/reject', [OrderAdminController::class, 'rejectPayment'])->name('orders.payment.reject');
        Route::get('orders/{order}/payment/receipt', [OrderAdminController::class, 'downloadPaymentReceipt'])->name('orders.payment.receipt');
        Route::get('orders/{order}/pdf', [OrderAdminController::class, 'downloadPdf'])->name('orders.pdf');
        Route::delete('orders/{order}', [OrderAdminController::class, 'destroy'])->name('orders.destroy');
    });
