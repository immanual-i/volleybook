<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\SessionSeries;
use App\Models\User;

class SessionSeriesPolicy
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

    public function update(User $user, SessionSeries $series): bool
    {
        return $this->viewAny($user, $series->group);
    }

    public function generate(User $user, SessionSeries $series): bool
    {
        return $series->is_active && $this->update($user, $series);
    }
}
