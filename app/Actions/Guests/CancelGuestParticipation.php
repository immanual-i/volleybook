<?php

namespace App\Actions\Guests;

use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\BookingStatus;
use App\Enums\GuestParticipationStatus;
use App\Events\WaitlistVacancyAvailable;
use App\Models\SessionParticipantGuest;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CancelGuestParticipation
{
    public function __construct(private LockVolleyballSession $lock, private RecordGuestParticipationActivity $record) {}

    public function execute(User $actor, VolleyballSession $session, int $participationId, string $reason): SessionParticipantGuest
    {
        return DB::transaction(function () use ($actor, $session, $participationId, $reason) {
            $session = $this->lock->execute($session);
            $participation = $session->guestParticipations()->lockForUpdate()->findOrFail($participationId)->setRelation('session', $session);
            Gate::forUser($actor)->authorize('cancel', $participation);
            if ($session->attendances()->where('guest_player_id', $participation->guest_player_id)->exists()) {
                throw ValidationException::withMessages(['guest' => 'Attendance has been recorded for this guest. Correct attendance instead of cancelling their participation.']);
            }
            $reason = trim($reason);
            Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']])->validate();
            $previous = $participation->status;
            $participation->forceFill(['status' => GuestParticipationStatus::Cancelled, 'cancelled_at' => now()])->save();
            $this->record->execute($participation, $actor, $previous, $reason);
            if ($session->bookings()->where('status', BookingStatus::Waitlisted)->exists()) {
                WaitlistVacancyAvailable::dispatch($session->id, $session->group_id);
            }

            return $participation;
        }, attempts: 3);
    }
}
