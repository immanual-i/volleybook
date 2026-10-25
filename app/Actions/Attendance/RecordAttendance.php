<?php

namespace App\Actions\Attendance;

use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Enums\GuestParticipationStatus;
use App\Models\Attendance;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecordAttendance
{
    public function __construct(private LockVolleyballSession $lock) {}

    public function execute(User $actor, VolleyballSession $session, ?int $userId, ?int $guestId, string $status): Attendance
    {
        return DB::transaction(function () use ($actor, $session, $userId, $guestId, $status) {
            $session = $this->lock->execute($session);
            Gate::forUser($actor)->authorize('recordAttendance', $session);
            Validator::make(['status' => $status], ['status' => ['required', Rule::enum(AttendanceStatus::class)]])->validate();
            if (($userId === null) === ($guestId === null)) {
                throw ValidationException::withMessages(['attendance' => 'Choose exactly one registered player or guest.']);
            }
            $confirmed = $userId !== null
                ? $session->bookings()->where('user_id', $userId)->where('status', BookingStatus::Approved)->exists()
                : $session->guestParticipations()->where('guest_player_id', $guestId)->where('status', GuestParticipationStatus::Approved)
                    ->whereHas('guest', fn ($query) => $query->where('group_id', $session->group_id))->exists();
            if (! $confirmed) {
                throw ValidationException::withMessages(['attendance' => 'Attendance is only available for a confirmed participant in this session.']);
            }
            $identity = ['volleyball_session_id' => $session->id, 'user_id' => $userId, 'guest_player_id' => $guestId];
            $attendance = Attendance::where($identity)->first() ?? new Attendance;
            $attendance->forceFill([...$identity, 'status' => $status, 'marked_by' => $actor->id, 'marked_at' => now()])->save();

            return $attendance;
        }, attempts: 3);
    }
}
