<?php

namespace App\Policies;

use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;

class VolleyballSessionPolicy
{
    public function __construct(private GroupPolicy $groups) {}

    public function view(User $user, VolleyballSession $session): bool
    {
        return $this->groups->view($user, $session->group)
            && ($this->groups->manageSessions($user, $session->group)
                || ($session->published_at !== null && $session->status !== SessionStatus::Draft));
    }

    public function create(User $user, Group $group): bool
    {
        return $this->groups->manageSessions($user, $group);
    }

    public function update(User $user, VolleyballSession $session): bool
    {
        return $this->groups->manageSessions($user, $session->group)
            && in_array($session->status, [SessionStatus::Draft, SessionStatus::Published], true)
            && $session->starts_at->isFuture();
    }

    public function publish(User $user, VolleyballSession $session): bool
    {
        return $this->groups->manageSessions($user, $session->group)
            && $session->status === SessionStatus::Draft && $session->starts_at->isFuture();
    }

    public function cancel(User $user, VolleyballSession $session): bool
    {
        return $this->groups->manageSessions($user, $session->group)
            && in_array($session->status, [SessionStatus::Draft, SessionStatus::Published], true)
            && $session->ends_at->isFuture();
    }

    public function delete(User $user, VolleyballSession $session): bool
    {
        return false;
    }
}
