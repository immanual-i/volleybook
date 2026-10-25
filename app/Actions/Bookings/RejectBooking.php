<?php

namespace App\Actions\Bookings;

use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class RejectBooking
{
    public function __construct(private LockVolleyballSession $lock, private RecordBookingActivity $record) {}

    public function execute(User $actor, VolleyballSession $session, int $bookingId, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($actor, $session, $bookingId, $reason) {
            $session = $this->lock->execute($session);
            $booking = $session->bookings()->lockForUpdate()->findOrFail($bookingId)->setRelation('session', $session);
            Gate::forUser($actor)->authorize('review', $booking);
            $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
            Validator::make(['reason' => $reason], ['reason' => ['nullable', 'string', 'max:1000']])->validate();
            $previous = $booking->status;
            $booking->forceFill(['status' => BookingStatus::Rejected, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'rejection_reason' => $reason])->save();
            $this->record->execute($booking, $actor, $previous, $reason);

            return $booking;
        }, attempts: 3);
    }
}
