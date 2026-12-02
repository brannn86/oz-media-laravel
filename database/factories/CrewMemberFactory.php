<?php

namespace Database\Factories;

use App\Models\CrewMember;
use App\Models\Station;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrewMember>
 */
class CrewMemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'station_id' => Station::factory(),
            'name' => fake()->name(),
            'role' => fake()->jobTitle(),
            'bio' => fake()->paragraph(),
            'social_links' => ['instagram' => 'https://instagram.com/'.fake()->unique()->userName()],
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
