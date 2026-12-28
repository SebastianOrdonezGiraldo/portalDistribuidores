<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Services\PendingTasksService;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Company\Models\CompanyIdentityRequest;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminPendingTasksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $orderNumber = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', config('app.timezone')));
        $this->admin = User::factory()->admin()->create();
    }

    public function test_nothing_pending_says_so_and_the_bell_has_no_number(): void
    {
        $this->assertSame([], app(PendingTasksService::class)->all());

        $this->actingAs($this->admin)->get('/admin')
            ->assertOk()
            ->assertSee('Estás al día. No hay nada por atender.')
            ->assertSee('Nada por atender')
            ->assertDontSee('admin-dashboard-notification-count');
    }

    public function test_every_task_is_counted_and_opens_a_list_with_the_same_orders(): void
    {
        $review = $this->order(['payment_status' => PaymentStatus::Confirming, 'payment_receipt_uploaded_at' => now()->subHour()]);
        $expiring = $this->order(['quote_expires_at' => now()->addHours(3)]);
        $paid = $this->order(['status' => OrderStatus::Sold, 'payment_status' => PaymentStatus::Validated]);
        // None of these is waiting for anyone today.
        $tomorrow = $this->order(['quote_expires_at' => now()->addDay()]);
        $expired = $this->order(['quote_expires_at' => now()->subHour(), 'quote_expired_at' => now()->subHour()]);
        $soldQuote = $this->order(['status' => OrderStatus::Sold]);
        $closed = $this->order(['status' => OrderStatus::Cancelled, 'payment_status' => PaymentStatus::Confirming]);

        $tasks = collect(app(PendingTasksService::class)->all())->keyBy('key');
        $this->assertSame(['payments' => 1, 'quotes' => 1, 'dispatch' => 1], $tasks->map(fn (array $task) => $task['count'])->all());
        $this->assertSame('Vence a la 1:00 p. m.', $tasks['quotes']['detail']);

        $others = [$tomorrow, $expired, $soldQuote, $closed];

        foreach (['payments' => $review, 'quotes' => $expiring, 'dispatch' => $paid] as $key => $order) {
            $response = $this->actingAs($this->admin)->get($tasks[$key]['href'])->assertOk()->assertSee($order->oc_number);

            foreach ($others as $other) {
                $response->assertDontSee($other->oc_number);
            }
        }
    }

    public function test_the_bell_is_in_every_admin_page_and_missing_advisors_count_once(): void
    {
        Distributor::create(['name' => 'Sin asesor 1', 'status' => 'active']);
        Distributor::create(['name' => 'Sin asesor 2', 'status' => 'active']);
        Distributor::create(['name' => 'Pendiente SAS', 'status' => 'pending_review']);

        $service = app(PendingTasksService::class);
        $tasks = $service->all();
        $this->assertSame(['companies', 'advisor'], array_column($tasks, 'key'));
        $this->assertSame([1, 2], array_column($tasks, 'count'));
        $this->assertSame(2, $service->badgeCount($tasks));

        foreach (['/admin', '/admin/orders', '/admin/products', '/admin/distributors'] as $path) {
            $this->actingAs($this->admin)->get($path)->assertOk()->assertSee('Por atender: 2')->assertSee('clientes sin asesor');
        }

        $this->actingAs($this->admin)->get($tasks[1]['href'])
            ->assertSee('Sin asesor 1')->assertSee('Sin asesor 2')->assertDontSee('Pendiente SAS');
    }

    public function test_customers_never_see_the_bell(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/empresa')->assertOk()->assertDontSee('admin-pending-panel');
    }

    public function test_an_identity_change_opens_the_company_or_the_list_when_there_are_several(): void
    {
        $first = $this->identityRequest('Uno');
        $task = fn (): array => collect(app(PendingTasksService::class)->all())->firstWhere('key', 'identity');
        $this->assertSame(route('admin.distributors.edit', $first), $task()['href']);

        $this->identityRequest('Dos');
        $this->assertSame(2, $task()['count']);
        $this->assertStringEndsWith('#cambios-de-identidad', $task()['href']);
        $this->actingAs($this->admin)->get('/admin/distributors')->assertSee('id="cambios-de-identidad"', false);
    }

    public function test_month_figures_compare_the_same_days_and_count_sales_when_they_are_sold(): void
    {
        $company = Distributor::create(['name' => 'Cliente', 'status' => 'active']);
        // Quoted in November, sold in December: a December sale.
        $this->soldOrder($company, 300000, quotedAt: '2026-11-20 09:00', soldAt: '2026-12-02 09:00');
        $this->soldOrder($company, 100000, quotedAt: '2026-12-05 09:00', soldAt: '2026-12-05 10:00');
        $this->soldOrder($company, 200000, quotedAt: '2026-11-03 09:00', soldAt: '2026-11-03 10:00');
        // After the same day of November: out of the comparison.
        $this->soldOrder($company, 900000, quotedAt: '2026-11-29 09:00', soldAt: '2026-11-29 10:00');
        // Sold and then cancelled is not a sale.
        $this->soldOrder($company, 700000, quotedAt: '2026-12-06 09:00', soldAt: '2026-12-06 10:00')->update(['status' => OrderStatus::Cancelled]);

        $month = $this->actingAs($this->admin)->get('/admin')->assertOk()->viewData('month');

        $this->assertSame('1 al 28 de diciembre', $month['range']);
        $this->assertSame('1 al 28 de noviembre', $month['previousRange']);
        $this->assertSame([
            ['label' => 'Pedidos', 'value' => '1', 'previous' => '2', 'change' => -50],
            ['label' => 'Vendido', 'value' => '$400.000', 'previous' => '$200.000', 'change' => 100],
            ['label' => 'Clientes que compraron', 'value' => '1', 'previous' => '1', 'change' => 0],
        ], $month['figures']);
    }

    public function test_recent_orders_show_advisor_payment_and_deadline(): void
    {
        $advisor = CommercialAdvisor::query()->create(['name' => 'Asesora Prueba', 'email' => 'asesora@example.test', 'whatsapp' => '3001234567', 'is_active' => true]);
        $company = Distributor::create(['name' => 'Cliente', 'status' => 'active']);
        $company->forceFill(['commercial_advisor_id' => $advisor->id])->save();
        $this->order(['distributor_id' => $company->id, 'quote_expires_at' => now()->addHours(3)]);
        $this->order(['payment_status' => PaymentStatus::Confirming, 'payment_method' => PaymentMethod::Nequi]);

        $this->actingAs($this->admin)->get('/admin')
            ->assertSee('Asesora Prueba')
            ->assertSee('Vence a la 1:00 p. m.')
            ->assertSee('Confirmando pago');
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes = []): Order
    {
        $this->orderNumber++;

        return Order::create(array_merge([
            'user_id' => $this->admin->id,
            'oc_number' => sprintf('CTC-9%05d', $this->orderNumber),
            'contact_name' => 'Contacto',
            'contact_email' => 'cliente@example.test',
            'company_name' => 'Empresa '.$this->orderNumber,
            'company_nit' => '900123456',
            'company_address' => 'Calle 1 # 2-3',
            'city' => 'Bogota',
            'phone' => '3001234567',
            'status' => OrderStatus::Submitted,
            'payment_status' => PaymentStatus::NotApplicable,
            'total_amount' => 150000,
        ], $attributes));
    }

    private function soldOrder(Distributor $company, int $total, string $quotedAt, string $soldAt): Order
    {
        $order = $this->order(['distributor_id' => $company->id, 'status' => OrderStatus::Sold, 'total_amount' => $total]);
        $order->forceFill(['created_at' => Carbon::parse($quotedAt, config('app.timezone'))])->save();
        $history = $order->statusHistory()->create(['from_status' => 'submitted', 'to_status' => 'sold']);
        $history->forceFill(['created_at' => Carbon::parse($soldAt, config('app.timezone'))])->save();

        return $order;
    }

    private function identityRequest(string $name): Distributor
    {
        $company = Distributor::create(['name' => $name, 'status' => 'active']);
        CompanyIdentityRequest::create([
            'distributor_id' => $company->id, 'previous_name' => $name, 'name' => $name.' SAS',
            'nit' => '900123456', 'reason' => 'Cambio', 'status' => CompanyIdentityRequest::PENDING,
        ]);

        return $company;
    }
}
