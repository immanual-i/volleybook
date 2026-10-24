<?php

namespace App\Actions\Groups;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddVerifiedMember
{
    public function execute(User $actor, Group $group, string $email): GroupUser
    {
        return DB::transaction(function () use ($actor, $group, $email) {
            $group = Group::query()->lockForUpdate()->findOrFail($group->id);
            Gate::forUser($actor)->authorize('manageMembers', $group);

            $email = Str::lower(trim($email));
            Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->validate();

            $user = User::where('email', $email)->whereNotNull('email_verified_at')->lockForUpdate()->first();

            if (! $user) {
                throw ValidationException::withMessages(['email' => 'No verified account with that email is available. Ask the player to register and verify their email first.']);
            }

            if ($group->memberships()->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This player is already a member of your group.']);
            }

            $membership = new GroupUser;
            $membership->forceFill(['user_id' => $user->id, 'role' => GroupRole::Player, 'joined_at' => now()]);
            $group->memberships()->save($membership);

            return $membership;
        }, attempts: 3);
    }
}
