<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Attendance> */
class AttendanceFactory extends Factory
{
    public function definition(): array
    {
        return ['volleyball_session_id' => VolleyballSession::factory()->published(),
            'user_id' => fn (array $attributes) => Booking::factory()->approved()->create(['volleyball_session_id' => $attributes['volleyball_session_id']])->user_id,
            'guest_player_id' => null, 'status' => 'present', 'marked_by' => User::factory(), 'marked_at' => now()];
    }
}
