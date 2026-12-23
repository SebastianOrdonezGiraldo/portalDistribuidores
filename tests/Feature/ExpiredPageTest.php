<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Laravel skips the CSRF check while testing, so these routes raise the same exception.
 */
class ExpiredPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function (): void {
            Route::post('/expired-form', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
            Route::post('/register/expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        });
    }

    public function test_guest_goes_back_to_login_with_a_message_in_spanish(): void
    {
        $this->post('/expired-form')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'La página llevaba mucho tiempo abierta. Vuelve a iniciar sesión.']);
    }

    public function test_signed_in_user_returns_to_the_page_and_can_try_again(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/expired-form', [], ['referer' => route('cart.index')])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('error', 'La página llevaba mucho tiempo abierta. Vuelve a intentarlo.');

        $this->actingAs($user)
            ->post('/expired-form', [], ['referer' => 'https://otro-sitio.example/pagina'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_half_filled_registration_keeps_its_data_but_not_the_password(): void
    {
        $this->post('/register/expired', ['name' => 'Ana', 'password' => 'secreta'], ['referer' => route('register')])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('email')
            ->assertSessionHasInput('name', 'Ana')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_json_requests_keep_the_419_status(): void
    {
        $this->postJson('/expired-form')->assertStatus(419)->assertJsonStructure(['message']);
    }

    public function test_the_cookie_notice_does_not_float_over_the_login_form(): void
    {
        $guest = (string) $this->get(route('login'))->assertOk()->getContent();
        $catalog = (string) $this->get(route('catalog.index'))->assertOk()->getContent();

        $notice = static fn (string $html): string => (string) preg_replace('/.*?<div\s+data-cookie-banner(.*?)>.*/s', '$1', $html, 1);

        $this->assertStringNotContainsString('fixed', $notice($guest));
        $this->assertStringContainsString('fixed', $notice($catalog));
    }
}
