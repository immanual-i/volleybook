<?php

namespace App\Actions\Accounts;

use App\Enums\GroupRole;
use App\Livewire\Actions\Logout;
use App\Models\Booking;
use App\Models\BookingActivity;
use App\Models\Group;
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

            if ($user->createdSessions()->exists()) {
                throw ValidationException::withMessages(['account' => 'Your account has created sessions and must be retained for session history. Contact your group admin.']);
            }

            if ($user->bookings()->exists() || Booking::where('reviewed_by', $user->id)->exists() || BookingActivity::where('actor_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['account' => 'Your account has booking history and must be retained for the group’s records. Contact your group admin.']);
            }

            foreach ($groups as $group) {
                if ($group->roleFor($user) === GroupRole::Admin
                    && $group->memberships()->where('role', GroupRole::Admin)->count() <= 1) {
                    throw ValidationException::withMessages(['account' => 'Assign another group admin before deleting your account.']);
                }
            }

            ($this->logout)();
            $user->delete();
        }, attempts: 3);
    }
}
