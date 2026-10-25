<?php

namespace App\Actions\Attendance;

use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Enums\GuestParticipationStatus;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MarkAllPresent
{
    public function __construct(private LockVolleyballSession $lock, private RecordAttendance $record) {}

    public function execute(User $actor, VolleyballSession $session): void
    {
        DB::transaction(function () use ($actor, $session) {
            $session = $this->lock->execute($session);
            Gate::forUser($actor)->authorize('recordAttendance', $session);
            // The outer session lock keeps this roster stable and the entire bulk change atomic.
            foreach ($session->bookings()->where('status', BookingStatus::Approved)->pluck('user_id') as $userId) {
                $this->record->execute($actor, $session, $userId, null, AttendanceStatus::Present->value);
            }
            foreach ($session->guestParticipations()->where('status', GuestParticipationStatus::Approved)->pluck('guest_player_id') as $guestId) {
                $this->record->execute($actor, $session, null, $guestId, AttendanceStatus::Present->value);
            }
        }, attempts: 3);
    }
}
