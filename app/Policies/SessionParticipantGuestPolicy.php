<?php

namespace App\Policies;

use App\Enums\GuestParticipationStatus;
use App\Enums\SessionStatus;
use App\Models\SessionParticipantGuest;
use App\Models\User;

class SessionParticipantGuestPolicy
{
    public function __construct(private GroupPolicy $groups) {}

    public function cancel(User $user, SessionParticipantGuest $participation): bool
    {
        return $this->groups->manageSessions($user, $participation->session->group)
            && $participation->session->status === SessionStatus::Published && $participation->session->ends_at->isFuture()
            && $participation->status === GuestParticipationStatus::Approved;
    }
}
