<?php

namespace App\Actions\Sessions;

use App\Actions\Bookings\RecordBookingActivity;
use App\Enums\BookingStatus;
use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CancelVolleyballSession
{
    public function __construct(private RecordBookingActivity $record) {}

    public function execute(User $actor, VolleyballSession $session): VolleyballSession
    {
        return DB::transaction(function () use ($actor, $session) {
            $group = Group::query()->lockForUpdate()->findOrFail($session->group_id);
            $session = $group->volleyballSessions()->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('cancel', $session);
            $session->forceFill(['status' => SessionStatus::Cancelled])->save();
            $bookings = $session->bookings()->whereIn('status', [BookingStatus::Pending, BookingStatus::Approved, BookingStatus::Waitlisted])->lockForUpdate()->get();
            foreach ($bookings as $booking) {
                $previous = $booking->status;
                $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()])->save();
                $booking->setRelation('session', $session);
                $this->record->execute($booking, $actor, $previous, 'Session cancelled.');
            }

            return $session;
        }, attempts: 3);
    }
}
