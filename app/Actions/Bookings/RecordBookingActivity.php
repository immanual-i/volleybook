<?php

namespace App\Actions\Bookings;

use App\Enums\BookingStatus;
use App\Events\BookingChanged;
use App\Models\Booking;
use App\Models\BookingActivity;
use App\Models\User;

class RecordBookingActivity
{
    public function execute(Booking $booking, User $actor, ?BookingStatus $previous, ?string $reason = null, bool $overflow = false, bool $waitlistOverride = false): void
    {
        $activity = new BookingActivity;
        $activity->forceFill([
            'booking_id' => $booking->id, 'actor_id' => $actor->id, 'from_status' => $previous, 'to_status' => $booking->status,
            'reason' => $reason, 'overflow_authorized' => $overflow, 'waitlist_override' => $waitlistOverride,
        ])->save();

        BookingChanged::dispatch($booking->id, $booking->volleyball_session_id, $booking->session->group_id, $booking->user_id, $actor->id, $previous, $booking->status, $activity->id);
    }
}
