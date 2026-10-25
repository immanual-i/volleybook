<?php

namespace Database\Factories;

use App\Models\GuestPlayer;
use App\Models\SessionParticipantGuest;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SessionParticipantGuest> */
class SessionParticipantGuestFactory extends Factory
{
    public function definition(): array
    {
        return ['volleyball_session_id' => VolleyballSession::factory()->published(),
            'guest_player_id' => fn (array $attributes) => GuestPlayer::factory()->create(['group_id' => VolleyballSession::whereKey($attributes['volleyball_session_id'])->firstOrFail()->group_id])->id,
            'status' => 'approved', 'added_by' => User::factory()];
    }
}
