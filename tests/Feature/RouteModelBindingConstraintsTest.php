<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Support\RouteKeyPattern;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Non-numeric or out-of-range ids in bigint-bound route segments must return
 * 404 instead of reaching PostgreSQL as `where id = 'abc'` (QueryException → 500),
 * while every id a bigint can hold must still reach the binding.
 */
class RouteModelBindingConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private const BIGINT_OVERFLOW = '9223372036854775808';

    public static function invalidIdUrls(): array
    {
        return [
            'submitted, letters' => ['get', '/orders/abc/submitted'],
            'submitted, mixed' => ['get', '/orders/12abc/submitted'],
            'submitted, bigint overflow' => ['get', '/orders/'.self::BIGINT_OVERFLOW.'/submitted'],
            'submitted, 20 digits' => ['get', '/orders/99999999999999999999/submitted'],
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
            'admin order show, overflow' => ['get', '/admin/orders/'.self::BIGINT_OVERFLOW],
            'admin order edit' => ['get', '/admin/orders/abc/edit'],
            'admin order pdf' => ['get', '/admin/orders/abc/pdf'],
            'admin order status' => ['patch', '/admin/orders/abc/status'],
            'admin order delete' => ['delete', '/admin/orders/abc'],
            'product show' => ['get', '/products/abc'],
            'tech sheet download' => ['get', '/documents/tech-sheet/abc'],
            'manual download' => ['get', '/documents/manual/abc'],
            'invima download' => ['get', '/documents/invima/abc'],
            'quick guide download' => ['get', '/documents/quick-guide/abc'],
            'calibration document download' => ['get', '/documents/calibration-document/abc'],
            'admin catalog banner delete' => ['delete', '/admin/catalog-banners/abc'],
            'admin product edit' => ['get', '/admin/products/abc/edit'],
            'admin category edit' => ['get', '/admin/categories/abc/edit'],
            'admin distributor edit' => ['get', '/admin/distributors/abc/edit'],
            'admin user edit' => ['get', '/admin/users/abc/edit'],
        ];
    }

    #[DataProvider('invalidIdUrls')]
    public function test_invalid_ids_return_404_for_admin(string $method, string $uri): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->actingAs(User::factory()->admin()->create())->{$method}($uri)->assertNotFound();
    }

    #[DataProvider('invalidIdUrls')]
    public function test_invalid_ids_return_404_for_guest(string $method, string $uri): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->{$method}($uri)->assertNotFound();
    }

    public function test_order_with_maximum_bigint_id_is_reachable(): void
    {
        $order = Order::factory()->create(['id' => PHP_INT_MAX]);

        $this->assertSame(RouteKeyPattern::BIGINT_MAX, (string) $order->getKey());

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/orders/'.RouteKeyPattern::BIGINT_MAX)
            ->assertOk()
            ->assertSee($order->oc_number);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/orders/'.self::BIGINT_OVERFLOW)
            ->assertNotFound();
    }

    public static function patternCases(): array
    {
        return [
            ['0', true],
            ['7', true],
            ['007', true],
            ['999999999999999999', true],
            ['1000000000000000000', true],
            ['9223372036854775799', true],
            ['9223372036854775806', true],
            [RouteKeyPattern::BIGINT_MAX, true],
            ['0'.RouteKeyPattern::BIGINT_MAX, true],
            [self::BIGINT_OVERFLOW, false],
            ['9223372036854775810', false],
            ['9223372036854775900', false],
            ['9300000000000000000', false],
            ['10000000000000000000', false],
            ['', false],
            ['-1', false],
            ['1.5', false],
            ['abc', false],
            ['12abc', false],
            [' 1', false],
        ];
    }

    #[DataProvider('patternCases')]
    public function test_bigint_pattern_matches_exactly_the_bigint_range(string $value, bool $expected): void
    {
        $this->assertSame($expected, preg_match('#^'.RouteKeyPattern::bigint().'$#', $value) === 1);
    }

    public function test_bigint_pattern_agrees_with_numeric_comparison_near_the_limit(): void
    {
        $regex = '#^'.RouteKeyPattern::bigint().'$#';

        // Every 19-digit value that differs from BIGINT_MAX in a single digit.
        foreach (range(0, 18) as $position) {
            foreach (range(0, 9) as $digit) {
                $value = RouteKeyPattern::BIGINT_MAX;
                $value[$position] = (string) $digit;

                if ($value[0] === '0') {
                    continue;
                }

                $fits = strcmp($value, RouteKeyPattern::BIGINT_MAX) <= 0;
                $this->assertSame($fits, preg_match($regex, $value) === 1, $value);
            }
        }
    }

    /**
     * Derived from the controllers, not from BIGINT_PARAMETERS: any route
     * parameter implicitly bound to a model with an integer key must carry
     * the constraint, so a new route or parameter name cannot slip through.
     */
    public function test_every_route_parameter_bound_to_an_integer_keyed_model_is_constrained(): void
    {
        $checked = [];
        $unconstrained = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $routeParameters = $route->parameterNames();

            foreach ($route->signatureParameters(['subClass' => Model::class]) as $parameter) {
                $name = $parameter->getName();

                if (! in_array($name, $routeParameters, true)) {
                    continue;
                }

                $modelClass = $parameter->getType()->getName();
                $model = new $modelClass;

                if ($model->getKeyType() !== 'int') {
                    continue;
                }

                $checked[$name] = true;

                if (($route->wheres[$name] ?? null) !== RouteKeyPattern::bigint()) {
                    $unconstrained[] = $route->uri().' {'.$name.'}';
                }
            }
        }

        $this->assertSame([], $unconstrained);
        $this->assertArrayHasKey('order', $checked);
        $this->assertArrayHasKey('productDocument', $checked);
        $this->assertArrayHasKey('catalogBanner', $checked);
    }
}
