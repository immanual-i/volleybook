<?php

namespace App\Policies;

use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\GuestPlayer;
use App\Models\User;
use App\Models\VolleyballSession;

class GuestPlayerPolicy
{
    public function __construct(private GroupPolicy $groups) {}

    public function viewAny(User $user, Group $group): bool
    {
        return $this->groups->manageSessions($user, $group);
    }

    public function create(User $user, Group $group): bool
    {
        return $this->viewAny($user, $group);
    }

    public function update(User $user, GuestPlayer $guest): bool
    {
        return $this->viewAny($user, $guest->group);
    }

    public function addToSession(User $user, GuestPlayer $guest, VolleyballSession $session): bool
    {
        return $guest->group_id === $session->group_id && $this->groups->manageSessions($user, $session->group)
            && $session->status === SessionStatus::Published && $session->published_at !== null && $session->starts_at->isFuture();
    }
}
