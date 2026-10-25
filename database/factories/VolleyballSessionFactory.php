<?php

namespace Database\Factories;

use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VolleyballSession> */
class VolleyballSessionFactory extends Factory
{
    public function definition(): array
    {
        $start = CarbonImmutable::now()->addWeek()->setTime(18, 0);

        return [
            'group_id' => Group::factory(),
            'created_by' => User::factory(),
            'title' => 'Evening volleyball',
            'description' => 'A friendly evening on court.',
            'location_name' => 'Community Sports Hall',
            'location_address' => null,
            'starts_at' => $start,
            'ends_at' => $start->addHours(2),
            'target_capacity' => 12,
            'max_capacity' => 14,
            'cancellation_deadline_at' => $start->subHours(12),
            'status' => SessionStatus::Draft,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => SessionStatus::Published, 'published_at' => now()]);
    }
}
