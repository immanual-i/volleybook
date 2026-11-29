<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\SessionSeries;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SessionSeries> */
class SessionSeriesFactory extends Factory
{
    public function definition(): array
    {
        return ['group_id' => Group::factory(), 'created_by' => User::factory(), 'generation_owner_id' => User::factory(), 'title' => 'Weekly volleyball',
            'location_name' => 'Community Sports Hall', 'timezone' => 'Europe/London', 'weekday' => 6, 'local_start_time' => '18:00', 'duration_minutes' => 120,
            'starts_on' => CarbonImmutable::now()->toDateString(), 'ends_on' => null, 'target_capacity' => 12, 'max_capacity' => 14, 'is_active' => true];
    }
}
