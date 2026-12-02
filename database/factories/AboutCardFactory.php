<?php

namespace Database\Factories;

use App\Models\AboutCard;
use App\Models\Station;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AboutCard>
 */
class AboutCardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'station_id' => Station::factory(),
            'title' => fake()->unique()->sentence(3),
            'body' => '<p>'.fake()->paragraph().'</p>',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
