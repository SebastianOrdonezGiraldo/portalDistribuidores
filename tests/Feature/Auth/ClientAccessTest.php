<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\AuthAccess\Mail\DistributorAccountActivatedMail;
use App\Modules\AuthAccess\Mail\DistributorRejectedMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\DistributorStatus;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ClientAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_to_the_order_opened_from_an_email(): void
    {
        $user = $this->client(DistributorStatus::Active);
        $order = Order::factory()->create(['distributor_id' => $user->distributor_id, 'user_id' => $user->id]);

        $this->get(route('orders.show', $order))->assertRedirect(route('login'));
        $this->login($user->email)->assertRedirect(route('orders.show', $order));
    }

    public function test_a_client_is_not_sent_to_an_admin_page(): void
    {
        $user = $this->client(DistributorStatus::Active);

        $this->get(route('admin.dashboard'));
        $this->login($user->email)->assertRedirect(route('catalog.index'));
    }

    public function test_capitals_in_the_email_do_not_matter(): void
    {
        Notification::fake();
        $user = $this->client(DistributorStatus::Active, 'Ana@Example.com');

        $this->login('aNA@example.com');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->post('/forgot-password', ['email' => 'ANA@example.com'])->assertSessionHasNoErrors();
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_admin_sees_and_approves_a_request_in_one_step(): void
    {
        Mail::fake();
        $user = $this->client(DistributorStatus::PendingReview);
        $advisor = CommercialAdvisor::factory()->create();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.dashboard'))->assertSee('1 empresa por aprobar');
        $this->get(route('admin.distributors.index', ['status' => 'pending_review']))->assertSee('Por aprobar')->assertSee('Revisar solicitud');
        $this->get(route('admin.distributors.edit', $user->distributor))->assertSee('Pide acceso al portal');

        $this->patch(route('admin.distributors.status', $user->distributor), ['status' => 'active', 'commercial_advisor_id' => $advisor->id])->assertSessionHasNoErrors();

        $this->assertTrue($user->distributor->fresh()->isActive());
        $this->assertSame($advisor->id, $user->distributor->fresh()->commercial_advisor_id);
        Mail::assertSent(DistributorAccountActivatedMail::class, 1);
    }

    public function test_activating_from_the_company_form_also_tells_the_client(): void
    {
        Mail::fake();
        $user = $this->client(DistributorStatus::PendingReview);
        $data = ['name' => 'Fisio SAS', 'status' => 'active', 'commercial_advisor_id' => CommercialAdvisor::factory()->create()->id];
        $this->actingAs(User::factory()->admin()->create());

        $this->put(route('admin.distributors.update', $user->distributor), $data)->assertSessionHasNoErrors();
        $this->put(route('admin.distributors.update', $user->distributor), $data);

        Mail::assertSent(DistributorAccountActivatedMail::class, 1);
    }

    public function test_rejection_needs_a_reason_and_the_client_receives_it(): void
    {
        Mail::fake();
        $user = $this->client(DistributorStatus::PendingReview);
        $url = route('admin.distributors.status', $user->distributor);
        $this->actingAs(User::factory()->admin()->create());

        $this->patch($url, ['status' => 'rejected'])->assertSessionHasErrors('rejection_reason');
        $this->patch($url, ['status' => 'rejected', 'rejection_reason' => 'Falta el RUT'])->assertSessionHasNoErrors();

        Mail::assertSent(DistributorRejectedMail::class, fn ($mail) => $mail->hasTo($user->email) && str_contains($mail->render(), 'Falta el RUT'));
        $this->get(route('admin.distributors.edit', $user->distributor))->assertSee('Falta el RUT');
    }

    public function test_the_client_sees_the_email_of_the_assigned_advisor(): void
    {
        $user = $this->client(DistributorStatus::Active);
        $user->distributor->update(['commercial_advisor_id' => CommercialAdvisor::factory()->create(['email' => 'asesor@example.test'])->id]);
        $general = config('legal.controller.email');

        $this->get(route('catalog.index'))->assertSee('mailto:'.$general, false);
        $this->actingAs($user->fresh())->get(route('catalog.index'))
            ->assertSee('mailto:asesor@example.test', false)
            ->assertDontSee('mailto:'.$general, false);

        (new DistributorRejectedMail($user, $user->distributor->fresh()))->assertSeeInHtml('asesor@example.test');
    }

    private function client(DistributorStatus $status, string $email = 'cliente@example.com'): User
    {
        $company = Distributor::factory()->create(['status' => $status, 'commercial_advisor_id' => null]);

        return User::factory()->create(['email' => $email, 'password' => 'password', 'distributor_id' => $company->id]);
    }

    private function login(string $email)
    {
        return $this->post('/login', ['email' => $email, 'password' => 'password']);
    }
}
