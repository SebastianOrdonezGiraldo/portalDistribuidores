<?php

use App\Modules\Company\Http\Controllers\CompanyBranchController;
use App\Modules\Company\Http\Controllers\CompanyDashboardController;
use App\Modules\Company\Http\Controllers\CompanyOrderController;
use App\Modules\Company\Http\Controllers\CompanyProfileController;
use App\Modules\Company\Http\Controllers\CompletePortalTourController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:distributor'])
    ->prefix('empresa')
    ->name('empresa.')
    ->group(function () {

        // Dashboard de empresa
        Route::get('/', CompanyDashboardController::class)->name('dashboard');

        // Historial de pedidos/cotizaciones
        Route::get('/pedidos', [CompanyOrderController::class, 'index'])->name('orders.index');
        Route::get('/pedidos/{order}/editar', [CompanyOrderController::class, 'edit'])->name('orders.edit');
        Route::put('/pedidos/{order}', [CompanyOrderController::class, 'update'])->name('orders.update');
        Route::get('/pedidos/{order}', [CompanyOrderController::class, 'show'])->name('orders.show');
        Route::get('/pedidos/{order}/pdf', [CompanyOrderController::class, 'downloadPdf'])->name('orders.pdf');
        Route::post('/pedidos/{order}/reordenar', [CompanyOrderController::class, 'reorder'])->name('orders.reorder');

        // Sucursales / Direcciones de entrega
        Route::get('/sucursales', [CompanyBranchController::class, 'index'])->name('branches.index');
        Route::get('/sucursales/nueva', [CompanyBranchController::class, 'create'])->name('branches.create');
        Route::post('/sucursales', [CompanyBranchController::class, 'store'])->name('branches.store');
        Route::get('/sucursales/{branch}/editar', [CompanyBranchController::class, 'edit'])->name('branches.edit');
        Route::put('/sucursales/{branch}', [CompanyBranchController::class, 'update'])->name('branches.update');
        Route::delete('/sucursales/{branch}', [CompanyBranchController::class, 'destroy'])->name('branches.destroy');
        Route::patch('/sucursales/{branch}/predeterminada', [CompanyBranchController::class, 'setDefault'])->name('branches.set-default');

        // Datos de la empresa
        Route::get('/perfil', [CompanyProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/perfil', [CompanyProfileController::class, 'update'])->name('profile.update');
        Route::post('/perfil/solicitud', [CompanyProfileController::class, 'requestIdentityChange'])
            ->middleware('throttle:6,1')
            ->name('profile.identity-request');

        Route::post('/tutorial/completar', CompletePortalTourController::class)->name('portal-tour.complete');

        // Usuarios de la empresa (deshabilitado: 1 cuenta por distribuidor)
        Route::redirect('/usuarios', '/empresa', 302);
        Route::redirect('/usuarios/{any}', '/empresa', 302)->where('any', '.*');
    });
