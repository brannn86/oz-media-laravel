<?php

namespace Database\Factories;

use App\Enums\ContentPillar;
use App\Enums\ContentPlatform;
use App\Enums\ContentType;
use App\Models\ContentItem;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentItem>
 */
class ContentItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => fn () => Department::query()->firstOrCreate(['slug' => Department::DIGITAL], ['name' => 'Digital'])->id,
            'title' => fake()->sentence(4),
            'pillar' => ContentPillar::Music,
            'platforms' => [ContentPlatform::InstagramFeed->value],
            'format' => 'Reels',
            'content_type' => ContentType::Rutin,
            'pic_id' => User::factory(),
            'approver_id' => User::factory(),
            'deadline' => now()->addDays(3),
        ];
    }
}
