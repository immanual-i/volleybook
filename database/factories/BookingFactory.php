<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return ['volleyball_session_id' => VolleyballSession::factory()->published(), 'user_id' => User::factory(), 'status' => BookingStatus::Pending];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => BookingStatus::Approved, 'reviewed_at' => now()]);
    }
}
