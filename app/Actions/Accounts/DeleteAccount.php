<?php

namespace App\Actions\Accounts;

use App\Enums\GroupRole;
use App\Livewire\Actions\Logout;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\BookingActivity;
use App\Models\Group;
use App\Models\GuestParticipationActivity;
use App\Models\GuestPlayer;
use App\Models\SessionParticipantGuest;
use App\Models\SessionSeries;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteAccount
{
    public function __construct(private Logout $logout) {}

    public function execute(User $user): void
    {
        DB::transaction(function () use ($user) {
            // Match membership mutations' group-first lock order, including across groups.
            $groups = Group::query()->whereHas('memberships', fn ($query) => $query->where('user_id', $user->id))
                ->orderBy('id')->lockForUpdate()->get();

            if (SessionSeries::where('created_by', $user->id)->orWhere('generation_owner_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['account' => 'Your account has weekly series history and must be retained. Contact your group admin.']);
            }

            if ($user->createdSessions()->exists()) {
                throw ValidationException::withMessages(['account' => 'Your account has created sessions and must be retained for session history. Contact your group admin.']);
            }

            if ($user->bookings()->exists() || Booking::where('reviewed_by', $user->id)->exists() || BookingActivity::where('actor_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['account' => 'Your account has booking history and must be retained for the group’s records. Contact your group admin.']);
            }

            if (GuestPlayer::where('created_by', $user->id)->exists() || SessionParticipantGuest::where('added_by', $user->id)->exists()
                || GuestParticipationActivity::where('actor_id', $user->id)->exists() || Attendance::where('marked_by', $user->id)->exists()) {
                throw ValidationException::withMessages(['account' => 'Your account has guest or attendance history and must be retained for the group’s records. Contact your group admin.']);
            }

            foreach ($groups as $group) {
                if ($group->roleFor($user) === GroupRole::Admin
                    && $group->memberships()->where('role', GroupRole::Admin)->count() <= 1) {
                    throw ValidationException::withMessages(['account' => 'Assign another group admin before deleting your account.']);
                }
            }

            ($this->logout)();
            $user->notifications()->delete();
            $user->delete();
        }, attempts: 3);
    }
}
