<?php

namespace App\Actions\Bookings;

use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MoveBookingToWaitlist
{
    public function __construct(private LockVolleyballSession $lock, private RecordBookingActivity $record) {}

    public function execute(User $actor, VolleyballSession $session, int $bookingId): Booking
    {
        return DB::transaction(function () use ($actor, $session, $bookingId) {
            $session = $this->lock->execute($session);
            $booking = $session->bookings()->lockForUpdate()->findOrFail($bookingId)->setRelation('session', $session);
            Gate::forUser($actor)->authorize('review', $booking);
            if ($booking->status === BookingStatus::Waitlisted) {
                return $booking;
            }
            $previous = $booking->status;
            $booking->forceFill(['status' => BookingStatus::Waitlisted, 'waitlisted_at' => now(), 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
            $this->record->execute($booking, $actor, $previous);

            return $booking;
        }, attempts: 3);
    }
}
