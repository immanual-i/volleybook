<?php

namespace App\Actions\Guests;

use App\Enums\GuestParticipationStatus;
use App\Events\GuestParticipationChanged;
use App\Models\GuestParticipationActivity;
use App\Models\SessionParticipantGuest;
use App\Models\User;

class RecordGuestParticipationActivity
{
    public function execute(SessionParticipantGuest $participation, User $actor, ?GuestParticipationStatus $previous, ?string $reason = null, bool $overflow = false, bool $waitlistOverride = false): void
    {
        $activity = new GuestParticipationActivity;
        $activity->forceFill(['participation_id' => $participation->id, 'actor_id' => $actor->id, 'from_status' => $previous, 'to_status' => $participation->status,
            'reason' => $reason, 'overflow_authorized' => $overflow, 'waitlist_override' => $waitlistOverride])->save();
        GuestParticipationChanged::dispatch($participation->id, $participation->volleyball_session_id, $participation->session->group_id, $participation->guest_player_id, $actor->id, $previous, $participation->status);
    }
}
