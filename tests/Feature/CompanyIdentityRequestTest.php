<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Company\Mail\CompanyIdentityRequestMail;
use App\Modules\Company\Models\CompanyIdentityRequest;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CompanyIdentityRequestTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $company;

    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.registration_notification_to' => 'admin@example.test']);
        $this->company = Distributor::factory()->create(['name' => 'Fisio SAS', 'nit' => '900111222', 'commercial_advisor_id' => CommercialAdvisor::factory()->state(['email' => 'asesor@example.test'])]);
        $this->client = User::factory()->create(['distributor_id' => $this->company->id, 'email' => 'cliente@example.test']);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_request_waits_for_the_admin_and_changes_nothing(): void
    {
        $this->send()->assertSessionHasNoErrors();

        $this->assertSame(['Fisio SAS', '900111222'], [$this->company->fresh()->name, $this->company->fresh()->nit]);
        Mail::assertQueued(CompanyIdentityRequestMail::class, 1);
        Mail::assertQueued(CompanyIdentityRequestMail::class, fn ($mail) => $mail->hasTo('asesor@example.test'));
        $this->get(route('empresa.profile.edit'))->assertSee('Tu solicitud está en revisión')->assertDontSee('Enviar solicitud');

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSeeInOrder(['>1<', 'cambio de Razón Social o NIT'], false);
        $this->get(route('admin.distributors.index'))->assertSee('Piden cambiar su Razón Social o NIT');
        $this->get(route('admin.distributors.edit', $this->company))->assertSee('Fisio Nueva SAS')->assertSee('Aprobar cambio');
    }

    public function test_without_an_active_advisor_the_general_address_hears_about_it(): void
    {
        $this->company->commercialAdvisor->update(['is_active' => false]);
        $this->send();

        Mail::assertQueued(CompanyIdentityRequestMail::class, fn ($mail) => $mail->hasTo('admin@example.test'));
    }

    public function test_only_one_request_at_a_time_and_it_must_change_something(): void
    {
        $this->send(['requested_name' => 'Fisio SAS', 'requested_nit' => '900111222'])->assertSessionHasErrors('requested_name', null, 'identity');
        $this->send();
        $this->send(['requested_name' => 'Otra'])->assertSessionHasErrors('requested_name', null, 'identity');

        $this->assertDatabaseCount('company_identity_requests', 1);
    }

    public function test_request_validates_the_nit(): void
    {
        Distributor::factory()->create(['nit' => '800555666']);

        foreach (['900.111-2', '800555666', ''] as $nit) {
            $this->send(['requested_nit' => $nit])->assertSessionHasErrors('requested_nit', null, 'identity');
        }
    }

    public function test_approval_applies_the_change_and_tells_the_client(): void
    {
        $this->send();
        $request = CompanyIdentityRequest::query()->sole();

        $this->actingAs($this->admin)->post(route('admin.distributors.identity-requests.approve', $request))->assertSessionHasNoErrors();

        $this->assertSame(['Fisio Nueva SAS', '900999888'], [$this->company->fresh()->name, $this->company->fresh()->nit]);
        $this->assertDatabaseHas('company_identity_requests', ['id' => $request->id, 'status' => 'approved', 'reviewed_by_user_id' => $this->admin->id]);
        Mail::assertQueued(CompanyIdentityRequestMail::class, fn ($mail) => $mail->hasTo('cliente@example.test') && $mail->status === 'approved');

        $this->post(route('admin.distributors.identity-requests.approve', $request))->assertSessionHasErrors();
    }

    public function test_rejection_needs_a_reason_and_keeps_the_data(): void
    {
        $this->send();
        $request = CompanyIdentityRequest::query()->sole();
        $url = route('admin.distributors.identity-requests.reject', $request);

        $this->actingAs($this->admin)->post($url)->assertSessionHasErrors('review_note');
        $this->post($url, ['review_note' => 'Falta el RUT'])->assertSessionHasNoErrors();

        $this->assertSame('Fisio SAS', $this->company->fresh()->name);
        (new CompanyIdentityRequestMail($request->fresh()))->assertSeeInHtml('Falta el RUT');
        $this->actingAs($this->client)->get(route('empresa.profile.edit'))->assertSee('Falta el RUT')->assertSee('Enviar solicitud');
    }

    public function test_approval_stops_if_another_company_took_the_nit(): void
    {
        $this->send();
        Distributor::factory()->create(['nit' => '900999888']);

        $this->actingAs($this->admin)
            ->post(route('admin.distributors.identity-requests.approve', CompanyIdentityRequest::query()->sole()))
            ->assertSessionHasErrors();

        $this->assertSame('900111222', $this->company->fresh()->nit);
    }

    public function test_client_cannot_approve(): void
    {
        $this->send();

        $this->post(route('admin.distributors.identity-requests.approve', CompanyIdentityRequest::query()->sole()))->assertForbidden();
    }

    public function test_admin_can_edit_the_nit_directly(): void
    {
        Distributor::factory()->create(['nit' => '800555666']);
        $update = fn (string $nit) => $this->actingAs($this->admin)->put(route('admin.distributors.update', $this->company), [
            'name' => 'Fisio SAS', 'nit' => $nit, 'status' => 'active', 'commercial_advisor_id' => $this->company->commercial_advisor_id,
        ]);

        $update('800555666')->assertSessionHasErrors('nit');
        $update('901000111')->assertSessionHasNoErrors();
        $this->assertSame('901000111', $this->company->fresh()->nit);
    }

    public function test_checkout_uses_the_registered_identity_even_if_another_is_posted(): void
    {
        $product = Product::factory()->create(['price' => 5000, 'stock' => 50]);
        $this->actingAs($this->client)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $page = $this->get(route('checkout.show'))->assertOk()
            ->assertSee('Fisio SAS')->assertDontSee('name="company_name"', false)->assertDontSee('name="company_nit"', false);

        $this->post(route('orders.store'), [
            'idempotency_key' => $page->viewData('checkoutKey'), 'cart_fingerprint' => $page->viewData('cartFingerprint'),
            'checkout_intent' => 'quote', 'company_name' => 'Otra SAS', 'company_nit' => '1',
            'contact_name' => 'Ana', 'contact_email' => 'ana@example.test', 'phone' => '3001112233',
            'company_address' => 'Calle 1', 'city' => 'Cali', 'department' => 'Valle del Cauca',
        ])->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(['Fisio SAS', '900111222'], [$order->company_name, $order->company_nit]);
    }

    public function test_company_without_nit_can_still_type_it_in_the_checkout(): void
    {
        $this->company->update(['nit' => null]);
        $product = Product::factory()->create(['price' => 5000, 'stock' => 50]);
        $this->actingAs($this->client)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $this->get(route('checkout.show'))->assertOk()
            ->assertSee('name="company_nit"', false)->assertDontSee('name="company_name"', false);
    }

    /** @param array<string, string> $data */
    private function send(array $data = [])
    {
        return $this->actingAs($this->client)->from(route('empresa.profile.edit'))->post(route('empresa.profile.identity-request'), array_merge([
            'requested_name' => 'Fisio Nueva SAS',
            'requested_nit' => '900999888',
            'reason' => 'Cambiamos de razón social',
        ], $data));
    }
}
