<?php

namespace App\Actions\Groups;

use App\Enums\BookingStatus;
use App\Enums\GroupRole;
use App\Models\Booking;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RemoveGroupMember
{
    public function execute(User $actor, Group $group, int $membershipId): void
    {
        DB::transaction(function () use ($actor, $group, $membershipId) {
            $group = Group::query()->lockForUpdate()->findOrFail($group->id);
            Gate::forUser($actor)->authorize('manageMembers', $group);

            $membership = $group->memberships()->lockForUpdate()->findOrFail($membershipId);
            Gate::forUser($actor)->authorize('delete', $membership);

            if (Booking::where('user_id', $membership->user_id)->whereIn('status', [BookingStatus::Pending, BookingStatus::Approved, BookingStatus::Waitlisted])
                ->whereHas('session', fn ($query) => $query->where('group_id', $group->id)->where('ends_at', '>', now()))->exists()) {
                throw ValidationException::withMessages(['membership' => 'Cancel this member’s active upcoming bookings before removing their membership.']);
            }

            if ($membership->role === GroupRole::Admin
                && $group->memberships()->where('role', GroupRole::Admin)->count() <= 1) {
                throw ValidationException::withMessages(['membership' => 'The group must keep at least one admin. Assign another admin first.']);
            }

            $membership->delete();
        }, attempts: 3);
    }
}
