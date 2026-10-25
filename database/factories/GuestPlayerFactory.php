<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\GuestPlayer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GuestPlayer> */
class GuestPlayerFactory extends Factory
{
    public function definition(): array
    {
        return ['group_id' => Group::factory(), 'name' => fake()->name(), 'email' => null, 'phone' => null, 'created_by' => User::factory()];
    }
}
