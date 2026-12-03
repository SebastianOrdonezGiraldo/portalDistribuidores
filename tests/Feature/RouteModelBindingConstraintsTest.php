<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Non-numeric or out-of-range ids in bigint-bound route segments must return
 * 404 instead of reaching PostgreSQL as `where id = 'abc'` (QueryException → 500).
 */
class RouteModelBindingConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private const NUMERIC_PARAMETERS = [
        'branch', 'category', 'distributor', 'document', 'order', 'photo', 'product', 'user', 'video',
    ];

    public static function invalidIdUrls(): array
    {
        return [
            'submitted, letters' => ['get', '/orders/abc/submitted'],
            'submitted, mixed' => ['get', '/orders/12abc/submitted'],
            'submitted, bigint overflow' => ['get', '/orders/99999999999999999999/submitted'],
            'submitted, negative' => ['get', '/orders/-1/submitted'],
            'show' => ['get', '/orders/abc'],
            'pdf' => ['get', '/orders/abc/pdf'],
            'payment status' => ['get', '/orders/abc/payment-status'],
            'payment receipt upload' => ['post', '/orders/abc/payment-receipt'],
            'payment upload link' => ['post', '/orders/abc/payment-upload-link'],
            'public receipt show' => ['get', '/pedidos/abc/comprobante'],
            'public receipt store' => ['post', '/pedidos/abc/comprobante'],
            'public receipt regenerate' => ['post', '/pedidos/abc/comprobante/regenerar'],
            'company order show' => ['get', '/empresa/pedidos/abc'],
            'company order edit' => ['get', '/empresa/pedidos/abc/editar'],
            'company order pdf' => ['get', '/empresa/pedidos/abc/pdf'],
            'admin order show' => ['get', '/admin/orders/abc'],
            'admin order edit' => ['get', '/admin/orders/abc/edit'],
            'admin order pdf' => ['get', '/admin/orders/abc/pdf'],
            'admin order status' => ['patch', '/admin/orders/abc/status'],
            'admin order delete' => ['delete', '/admin/orders/abc'],
            'product show' => ['get', '/products/abc'],
            'admin product edit' => ['get', '/admin/products/abc/edit'],
            'admin category edit' => ['get', '/admin/categories/abc/edit'],
            'admin distributor edit' => ['get', '/admin/distributors/abc/edit'],
            'admin user edit' => ['get', '/admin/users/abc/edit'],
        ];
    }

    #[DataProvider('invalidIdUrls')]
    public function test_non_numeric_ids_return_404_for_admin(string $method, string $uri): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->{$method}($uri)->assertNotFound();
    }

    #[DataProvider('invalidIdUrls')]
    public function test_non_numeric_ids_return_404_for_guest(string $method, string $uri): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->{$method}($uri)->assertNotFound();
    }

    public function test_every_bigint_bound_route_parameter_is_constrained_to_digits(): void
    {
        $unconstrained = collect(RouteFacade::getRoutes()->getRoutes())
            ->flatMap(fn (Route $route) => collect($route->parameterNames())
                ->intersect(self::NUMERIC_PARAMETERS)
                ->reject(fn (string $name) => ($route->wheres[$name] ?? null) === '[0-9]{1,18}')
                ->map(fn (string $name) => $route->uri().' {'.$name.'}'))
            ->values()
            ->all();

        $this->assertSame([], $unconstrained);
    }
}
