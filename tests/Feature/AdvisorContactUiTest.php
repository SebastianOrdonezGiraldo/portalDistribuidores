<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdvisorContactUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_sees_the_whatsapp_of_its_own_advisor_in_any_tier(): void
    {
        $advisor = CommercialAdvisor::factory()->create(['whatsapp' => '573111111111']);
        CommercialAdvisor::factory()->create(['whatsapp' => '573222222222']);

        foreach (DistributorTier::cases() as $tier) {
            $this->actingAs($this->userForTier($tier, $advisor))
                ->get(route('catalog.index'))
                ->assertOk()
                ->assertSee('href="https://wa.me/573111111111?text=', false)
                ->assertDontSee('https://wa.me/573222222222', false);
        }
    }

    public function test_client_without_active_advisor_uses_general_support(): void
    {
        config(['commerce.support.whatsapp_number' => '573333333333']);

        foreach ([null, CommercialAdvisor::factory()->inactive()->create(['whatsapp' => '573111111111'])] as $advisor) {
            $this->actingAs($this->userForTier(DistributorTier::Silver, $advisor))
                ->get(route('catalog.index'))
                ->assertOk()
                ->assertSee('https://wa.me/573333333333', false)
                ->assertDontSee('https://wa.me/573111111111', false);
        }
    }

    public function test_guest_uses_general_support_whatsapp(): void
    {
        config(['commerce.support.whatsapp_number' => '573333333333']);
        CommercialAdvisor::factory()->create(['whatsapp' => '573111111111']);

        $response = $this->get(route('catalog.index'));

        $response->assertOk()
            ->assertSee('https://wa.me/573333333333', false)
            ->assertSee('href="https://wa.me/573333333333?text=', false)
            ->assertDontSee('https://wa.me/573111111111', false);
    }

    public function test_missing_support_number_does_not_render_internal_fallback_link(): void
    {
        $floatingBubble = view('layouts.partials.whatsapp-float', [
            'currentAdvisor' => null,
            'supportWhatsappUrl' => null,
        ])->render();

        $this->assertStringNotContainsString('catalog-support-bubble--whatsapp', $floatingBubble);
    }

    private function userForTier(DistributorTier $tier, ?CommercialAdvisor $advisor): User
    {
        $distributor = Distributor::factory()->create([
            'tier' => $tier,
            'status' => 'active',
            'commercial_advisor_id' => $advisor?->id,
        ]);

        return User::factory()->create([
            'role' => UserRole::Distributor,
            'distributor_id' => $distributor->id,
            'email_verified_at' => now(),
        ]);
    }
}
