<?php

namespace App\Actions\Bookings;

use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\BookingStatus;
use App\Events\WaitlistVacancyAvailable;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CancelBooking
{
    public function __construct(private LockVolleyballSession $lock, private RecordBookingActivity $record) {}

    public function execute(User $actor, VolleyballSession $session, int $bookingId, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($actor, $session, $bookingId, $reason) {
            $session = $this->lock->execute($session);
            $booking = $session->bookings()->lockForUpdate()->findOrFail($bookingId)->setRelation('session', $session);
            Gate::forUser($actor)->authorize('cancel', $booking);
            if ($session->attendances()->where('user_id', $booking->user_id)->exists()) {
                throw ValidationException::withMessages(['booking' => 'Attendance has been recorded for this player. Correct attendance instead of cancelling their participation.']);
            }
            $administrative = ! Gate::forUser($actor)->allows('withdraw', $booking);
            $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
            Validator::make(['reason' => $reason], ['reason' => [$administrative ? 'required' : 'nullable', 'string', 'max:1000']])->validate();
            $previous = $booking->status;
            $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()])->save();
            $this->record->execute($booking, $actor, $previous, $reason);
            if ($previous === BookingStatus::Approved && $session->bookings()->where('status', BookingStatus::Waitlisted)->exists()) {
                WaitlistVacancyAvailable::dispatch($session->id, $session->group_id);
            }

            return $booking;
        }, attempts: 3);
    }
}
