<?php

namespace Database\Factories;

use App\Modules\Orders\Models\CommercialAdvisor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommercialAdvisor>
 */
class CommercialAdvisorFactory extends Factory
{
    protected $model = CommercialAdvisor::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'whatsapp' => fake()->unique()->numerify('573#########'),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
