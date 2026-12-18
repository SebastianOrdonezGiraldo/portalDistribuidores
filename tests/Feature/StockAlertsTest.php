<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAttribute;
use App\Modules\Catalog\Models\ProductAttributeValue;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\StockAlerts\Enums\AlertChannel;
use App\Modules\StockAlerts\Enums\DeliveryStatus;
use App\Modules\StockAlerts\Enums\StockAlertStatus;
use App\Modules\StockAlerts\Jobs\SendStockAlertJob;
use App\Modules\StockAlerts\Mail\BackInStockMail;
use App\Modules\StockAlerts\Models\StockAlert;
use App\Modules\StockAlerts\Services\StockAlertDispatcher;
use App\Modules\StockAlerts\Services\StockAlertService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StockAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        Http::preventStrayRequests();
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.token' => 'test-token',
            'services.whatsapp.allowed_recipients' => ['573001112233'],
        ]);

        $advisor = CommercialAdvisor::factory()->create(['name' => 'Sebastian', 'email' => 'sebastian@example.test', 'whatsapp_phone_number_id' => '111222333']);
        $this->user = User::factory()->create([
            'name' => 'Cliente Uno',
            'distributor_id' => Distributor::factory()->create(['commercial_advisor_id' => $advisor->id])->id,
        ]);
        $this->product = Product::factory()->create(['name' => 'Camilla plegable', 'stock' => 0, 'is_active' => true]);
    }

    public function test_client_asks_updates_and_cancels_a_single_alert(): void
    {
        $this->actingAs($this->user);

        $this->postJson(route('stock-alerts.store'), $this->payload())->assertOk()->assertJson(['active' => true]);
        $this->postJson(route('stock-alerts.store'), $this->payload([
            'channels' => ['email', 'whatsapp'],
            'phone' => '300 111 2233',
            'whatsapp_consent' => '1',
        ]))->assertOk();

        $alert = StockAlert::query()->sole();
        $this->assertTrue($alert->by_email);
        $this->assertSame('573001112233', $alert->whatsapp_phone);
        $this->assertNotNull($alert->whatsapp_consented_at);

        $this->deleteJson(route('stock-alerts.destroy'), ['product_id' => $this->product->id])->assertOk()->assertJson(['active' => false]);
        $this->assertSame(StockAlertStatus::Cancelled, $alert->fresh()->status);

        $this->postJson(route('stock-alerts.store'), $this->payload())->assertOk();
        $this->assertSame(2, StockAlert::query()->count());
    }

    public function test_whatsapp_needs_a_colombian_mobile_and_consent(): void
    {
        $this->actingAs($this->user);

        $this->postJson(route('stock-alerts.store'), $this->payload(['channels' => []]))->assertJsonValidationErrors('channels');
        $this->postJson(route('stock-alerts.store'), $this->payload(['channels' => ['whatsapp'], 'phone' => '6012345678']))
            ->assertJsonValidationErrors(['phone', 'whatsapp_consent']);
        $this->assertSame(0, StockAlert::query()->count());
    }

    public function test_whatsapp_is_refused_when_the_advisor_cannot_send_it(): void
    {
        $this->user->distributor->commercialAdvisor->update(['whatsapp_phone_number_id' => null]);

        $this->actingAs($this->user)
            ->postJson(route('stock-alerts.store'), $this->payload(['channels' => ['whatsapp'], 'phone' => '3001112233', 'whatsapp_consent' => '1']))
            ->assertJsonValidationErrors('channels');
        $this->get(route('catalog.index'))->assertOk()->assertDontSee('data-stock-alert-whatsapp', false);
    }

    public function test_available_inactive_or_foreign_items_are_rejected(): void
    {
        $this->actingAs($this->user);
        $variant = $this->variant(0);

        $this->postJson(route('stock-alerts.store'), $this->payload(['variant_id' => $variant->id]))->assertJsonValidationErrors('variant_id');
        $this->postJson(route('stock-alerts.store'), $this->payload(['product_id' => $variant->product_id]))->assertJsonValidationErrors('variant_id');
        $this->postJson(route('stock-alerts.store'), $this->payload(['product_id' => $variant->product_id, 'variant_id' => $variant->id]))->assertOk();

        $this->product->update(['stock' => 5]);
        $this->postJson(route('stock-alerts.store'), $this->payload())->assertJsonValidationErrors('product_id');
        $this->product->update(['stock' => 0, 'is_active' => false]);
        $this->postJson(route('stock-alerts.store'), $this->payload())->assertJsonValidationErrors('product_id');
    }

    public function test_guests_are_sent_to_login_and_admins_are_refused(): void
    {
        $this->postJson(route('stock-alerts.store'), ['product_id' => $this->product->id])
            ->assertUnauthorized()
            ->assertJson(['requires_login' => true]);
        $this->deleteJson(route('stock-alerts.destroy'), ['product_id' => $this->product->id])->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('stock-alerts.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_guest_returns_to_the_product_after_signing_in(): void
    {
        $this->postJson(route('stock-alerts.store'), ['product_id' => $this->product->id])->assertUnauthorized();

        $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])
            ->assertRedirect(route('products.show', $this->product));
    }

    public function test_buttons_show_the_state_of_each_viewer(): void
    {
        $this->get(route('catalog.index'))->assertOk()->assertSee('Avísame cuando haya')->assertDontSee('data-stock-alert-modal', false);

        $this->alert();
        $this->actingAs($this->user);
        $this->get(route('catalog.index'))->assertOk()->assertSee('Te vamos a avisar')->assertSee('data-stock-alert-modal', false);
        $this->get(route('products.show', $this->product))->assertOk()->assertSee('Te vamos a avisar')->assertDontSee('No disponible');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('catalog.index'))->assertOk()->assertDontSee('Avísame cuando haya');
        $this->get(route('admin.products.index', ['sort' => 'most_awaited']))->assertOk()->assertSee('1 cliente lo espera');
    }

    public function test_alerts_are_queued_once_per_channel_when_a_free_unit_exists(): void
    {
        Queue::fake();
        $alert = $this->alert(['whatsapp_phone' => '573001112233']);
        $dispatcher = app(StockAlertDispatcher::class);

        $this->product->forceFill(['stock' => 3, 'reserved_stock' => 3])->save();
        $this->assertSame(0, $dispatcher->dispatchAvailable());

        $this->product->forceFill(['reserved_stock' => 2])->save();
        $this->assertSame(1, $dispatcher->dispatchAvailable());
        $this->assertSame(0, $dispatcher->dispatchAvailable());

        Queue::assertPushed(SendStockAlertJob::class, 2);
        $this->assertSame(StockAlertStatus::Notified, $alert->fresh()->status);
    }

    public function test_variant_alerts_wait_for_their_own_variant(): void
    {
        Queue::fake();
        $variant = $this->variant(0);
        $variant->product->update(['stock' => 50]);
        $this->alert(['product_id' => $variant->product_id, 'product_variant_id' => $variant->id]);

        $this->artisan('stock-alerts:dispatch')->assertSuccessful();
        Queue::assertNothingPushed();

        $variant->update(['stock' => 1]);
        $this->artisan('stock-alerts:dispatch')->assertSuccessful();
        Queue::assertPushed(SendStockAlertJob::class, 1);
    }

    public function test_suspended_clients_are_not_notified(): void
    {
        Queue::fake();
        $this->alert();
        $this->product->update(['stock' => 5]);
        $this->user->distributor->update(['status' => DistributorStatus::Suspended]);

        $this->assertSame(0, app(StockAlertDispatcher::class)->dispatchAvailable());
    }

    public function test_email_is_sent_once_and_replies_go_to_the_advisor(): void
    {
        Mail::fake();
        $alert = $this->queuedAlert();

        $this->runJob($alert, AlertChannel::Email);
        $this->runJob($alert, AlertChannel::Email);

        Mail::assertSentCount(1);
        Mail::assertSent(BackInStockMail::class, function (BackInStockMail $mail): bool {
            $mail->assertSeeInHtml('Camilla plegable');
            $mail->assertSeeInText('/products/'.$this->product->id);

            return $mail->hasTo($this->user->email) && $mail->hasReplyTo('sebastian@example.test');
        });
        $this->assertSame(DeliveryStatus::Sent, $alert->fresh()->email_status);
    }

    public function test_whatsapp_goes_out_from_the_current_advisor_number(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $alert = $this->queuedAlert();
        $this->user->distributor->update([
            'commercial_advisor_id' => CommercialAdvisor::factory()->create(['name' => 'Stefania', 'whatsapp_phone_number_id' => '999888777'])->id,
        ]);

        $this->runJob($alert, AlertChannel::Whatsapp);

        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/999888777/messages')
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['to'] === '573001112233'
            && $request['template']['name'] === 'aviso_producto_disponible'
            && array_column($request['template']['components'][0]['parameters'], 'text') === ['Cliente Uno', 'Stefania', 'Camilla plegable', $this->product->sku]
            && $request['template']['components'][1]['parameters'][0]['text'] === (string) $this->product->id);
        $this->assertSame('wamid.1', $alert->fresh()->whatsapp_message_id);
        $this->assertSame(DeliveryStatus::Queued, $alert->fresh()->email_status);
    }

    public function test_outside_production_only_listed_numbers_receive_whatsapp(): void
    {
        Http::fake();
        $alert = $this->queuedAlert(['whatsapp_phone' => '573009998877']);

        $this->runJob($alert, AlertChannel::Whatsapp);

        Http::assertNothingSent();
        $this->assertSame(DeliveryStatus::Skipped, $alert->fresh()->whatsapp_status);
    }

    public function test_temporary_meta_errors_are_retried_and_final_ones_recorded(): void
    {
        Http::fakeSequence()
            ->push(['error' => ['code' => 130429, 'message' => 'Rate limit hit']], 429)
            ->push(['error' => ['code' => 132001, 'message' => 'Template does not exist']], 404);
        $alert = $this->queuedAlert();

        try {
            $this->runJob($alert, AlertChannel::Whatsapp);
            $this->fail('A temporary error must reach the queue to be retried.');
        } catch (RequestException) {
            $this->assertSame(DeliveryStatus::Queued, $alert->fresh()->whatsapp_status);
        }

        $this->runJob($alert, AlertChannel::Whatsapp);
        $this->assertSame(DeliveryStatus::Failed, $alert->fresh()->whatsapp_status);
        $this->assertStringContainsString('132001', (string) $alert->fresh()->whatsapp_error);
    }

    public function test_alert_reopens_when_the_item_sells_out_before_sending(): void
    {
        Mail::fake();
        $alert = $this->queuedAlert();
        $this->product->update(['stock' => 0]);

        $this->runJob($alert, AlertChannel::Email);

        Mail::assertNothingSent();
        $this->assertSame(StockAlertStatus::Pending, $alert->fresh()->status);

        // Told by email already: it must not reopen and repeat that email later.
        $told = $this->queuedAlert(['email_status' => DeliveryStatus::Sent], User::factory()->create(['distributor_id' => Distributor::factory()]));
        $this->product->update(['stock' => 0]);
        $this->runJob($told, AlertChannel::Whatsapp);
        $this->assertSame(StockAlertStatus::Notified, $told->fresh()->status);
        $this->assertSame(DeliveryStatus::Skipped, $told->fresh()->whatsapp_status);
    }

    public function test_reopening_yields_to_a_newer_alert_of_the_same_client(): void
    {
        Mail::fake();
        $old = $this->queuedAlert();
        $this->product->update(['stock' => 0]);
        app(StockAlertService::class)->subscribe($this->user, $this->product->id, null, true, null);

        $this->runJob($old, AlertChannel::Email);

        Mail::assertNothingSent();
        $this->assertSame(1, StockAlert::query()->where('status', StockAlertStatus::Pending)->count());
    }

    private function runJob(StockAlert $alert, AlertChannel $channel): void
    {
        app()->call([new SendStockAlertJob($alert->id, $channel), 'handle']);
    }

    /** @param array<string, mixed> $attributes */
    private function alert(array $attributes = [], ?User $user = null): StockAlert
    {
        $alert = new StockAlert;
        $alert->forceFill([
            'user_id' => ($user ?? $this->user)->id,
            'product_id' => $this->product->id,
            'status' => StockAlertStatus::Pending,
            'by_email' => true,
            ...$attributes,
        ])->save();

        return $alert;
    }

    /** @param array<string, mixed> $attributes */
    private function queuedAlert(array $attributes = [], ?User $user = null): StockAlert
    {
        $this->product->update(['stock' => 5]);

        return $this->alert([
            'status' => StockAlertStatus::Notified,
            'whatsapp_phone' => '573001112233',
            'email_status' => DeliveryStatus::Queued,
            'whatsapp_status' => DeliveryStatus::Queued,
            ...$attributes,
        ], $user);
    }

    private function variant(int $stock): ProductVariant
    {
        $attribute = ProductAttribute::query()->create(['name' => 'Color', 'slug' => 'color-alert']);
        $value = ProductAttributeValue::query()->create(['product_attribute_id' => $attribute->id, 'value' => 'Azul', 'slug' => 'azul']);
        $product = Product::factory()->create(['stock' => 0, 'is_active' => true, 'variant_attribute_id' => $attribute->id]);

        return ProductVariant::query()->create([
            'product_id' => $product->id,
            'product_attribute_value_id' => $value->id,
            'price' => 1000,
            'silver_price' => 1200,
            'stock' => $stock,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['product_id' => $this->product->id, 'channels' => ['email'], ...$overrides];
    }
}
