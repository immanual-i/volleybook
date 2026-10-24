<?php

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;

class GroupPolicy
{
    public function view(User $user, Group $group): bool
    {
        return $user->hasVerifiedEmail()
            && $group->is_active
            && $group->isDefault()
            && $group->roleFor($user) !== null;
    }

    public function manageMembers(User $user, Group $group): bool
    {
        return $this->view($user, $group) && $group->roleFor($user) === GroupRole::Admin;
    }

    public function manageSessions(User $user, Group $group): bool
    {
        return $this->view($user, $group) && ($group->roleFor($user)?->canOrganise() ?? false);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, Group $group): bool
    {
        return false;
    }
}
