<?php

namespace App\Actions\Bookings;

use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class RequestSessionBooking
{
    public function __construct(private LockVolleyballSession $lock, private RecordBookingActivity $record) {}

    public function execute(User $actor, VolleyballSession $session): Booking
    {
        $key = 'booking-requests:'.$actor->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['booking' => 'Too many booking requests. Please try again in a minute.']);
        }
        RateLimiter::hit($key, 60);

        return DB::transaction(function () use ($actor, $session) {
            $session = $this->lock->execute($session);
            Gate::forUser($actor)->authorize('create', [Booking::class, $session]);
            $booking = $session->bookings()->where('user_id', $actor->id)->lockForUpdate()->first();
            if ($booking?->status->isActive()) {
                throw ValidationException::withMessages(['booking' => 'You already have an active booking request for this session.']);
            }
            $previous = $booking?->status;
            $booking ??= new Booking;
            $booking->forceFill([
                'volleyball_session_id' => $session->id, 'user_id' => $actor->id, 'status' => BookingStatus::Pending,
                'reviewed_by' => null, 'reviewed_at' => null, 'rejection_reason' => null, 'waitlisted_at' => null, 'cancelled_at' => null,
            ])->save();
            $booking->setRelation('session', $session);
            $this->record->execute($booking, $actor, $previous);

            return $booking;
        }, attempts: 3);
    }
}
