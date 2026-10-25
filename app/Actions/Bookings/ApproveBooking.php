<?php

namespace App\Actions\Bookings;

use App\Actions\Participants\EnsureParticipantCapacity;
use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveBooking
{
    public function __construct(private LockVolleyballSession $lock, private RecordBookingActivity $record, private EnsureParticipantCapacity $capacity) {}

    public function execute(User $actor, VolleyballSession $session, int $bookingId, bool $overflow = false, bool $waitlistOverride = false, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($actor, $session, $bookingId, $overflow, $waitlistOverride, $reason) {
            $session = $this->lock->execute($session);
            $booking = $session->bookings()->lockForUpdate()->findOrFail($bookingId)->setRelation('session', $session);
            Gate::forUser($actor)->authorize('approve', $booking);
            $player = $booking->user;
            if (! $player->hasVerifiedEmail() || $session->group->roleFor($player) === null) {
                throw ValidationException::withMessages(['booking' => 'Only a verified current group member can be approved.']);
            }

            $decision = $this->capacity->execute($session, $booking->id, $overflow, $waitlistOverride, $reason);

            $previous = $booking->status;
            $booking->forceFill(['status' => BookingStatus::Approved, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'rejection_reason' => null])->save();
            $this->record->execute($booking, $actor, $previous, $decision['reason'], $decision['overflow'], $decision['waitlist_override']);

            return $booking;
        }, attempts: 3);
    }
}
