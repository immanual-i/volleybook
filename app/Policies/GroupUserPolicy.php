<?php

namespace App\Policies;

use App\Models\GroupUser;
use App\Models\User;

class GroupUserPolicy
{
    public function __construct(private GroupPolicy $groups) {}

    public function update(User $user, GroupUser $membership): bool
    {
        return $this->groups->manageMembers($user, $membership->group);
    }

    public function delete(User $user, GroupUser $membership): bool
    {
        return $this->groups->manageMembers($user, $membership->group);
    }
}
