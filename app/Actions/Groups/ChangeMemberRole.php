<?php

namespace App\Actions\Groups;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ChangeMemberRole
{
    public function execute(User $actor, Group $group, int $membershipId, GroupRole $role): GroupUser
    {
        return DB::transaction(function () use ($actor, $group, $membershipId, $role) {
            $group = Group::query()->lockForUpdate()->findOrFail($group->id);
            Gate::forUser($actor)->authorize('manageMembers', $group);

            $membership = $group->memberships()->lockForUpdate()->findOrFail($membershipId);
            Gate::forUser($actor)->authorize('update', $membership);

            if ($membership->role === GroupRole::Admin && $role !== GroupRole::Admin
                && $group->memberships()->where('role', GroupRole::Admin)->count() <= 1) {
                throw ValidationException::withMessages(['membership' => 'The group must keep at least one admin. Assign another admin first.']);
            }

            $membership->forceFill(['role' => $role])->save();

            return $membership;
        }, attempts: 3);
    }
}
