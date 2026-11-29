<?php

namespace App\Actions\Sessions;

use App\Actions\Bookings\RecordBookingActivity;
use App\Actions\Guests\RecordGuestParticipationActivity;
use App\Enums\BookingStatus;
use App\Enums\GuestParticipationStatus;
use App\Enums\SessionStatus;
use App\Events\SessionCancelled;
use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CancelVolleyballSession
{
    public function __construct(private RecordBookingActivity $record, private RecordGuestParticipationActivity $guestRecord) {}

    public function execute(User $actor, VolleyballSession $session): VolleyballSession
    {
        return DB::transaction(function () use ($actor, $session) {
            $group = Group::query()->lockForUpdate()->findOrFail($session->group_id);
            $session = $group->volleyballSessions()->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('cancel', $session);
            if ($session->attendances()->exists()) {
                throw ValidationException::withMessages(['session' => 'Attendance has been recorded. Correct attendance instead of cancelling this session.']);
            }
            $session->forceFill(['status' => SessionStatus::Cancelled])->save();
            $bookings = $session->bookings()->whereIn('status', [BookingStatus::Pending, BookingStatus::Approved, BookingStatus::Waitlisted])->lockForUpdate()->get();
            $playerIds = [];
            foreach ($bookings as $booking) {
                $playerIds[] = $booking->user_id;
                $previous = $booking->status;
                $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()])->save();
                $booking->setRelation('session', $session);
                $this->record->execute($booking, $actor, $previous, 'Session cancelled.');
            }

            foreach ($session->guestParticipations()->where('status', GuestParticipationStatus::Approved)->lockForUpdate()->get() as $participation) {
                $participation->forceFill(['status' => GuestParticipationStatus::Cancelled, 'cancelled_at' => now()])->save();
                $participation->setRelation('session', $session);
                $this->guestRecord->execute($participation, $actor, GuestParticipationStatus::Approved, 'Session cancelled.');
            }

            SessionCancelled::dispatch($session->id, $session->group_id, $playerIds);

            return $session;
        }, attempts: 3);
    }
}
