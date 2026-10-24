<?php

namespace Database\Factories;

use App\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Group> */
class GroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Volleyball',
            'slug' => fake()->unique()->slug(2),
            'description' => 'A friendly local volleyball community.',
            'timezone' => 'Europe/London',
            'is_active' => true,
        ];
    }

    public function defaultGroup(): static
    {
        return $this->state(fn () => ['slug' => config('volleyhub.default_group_slug')]);
    }
}
