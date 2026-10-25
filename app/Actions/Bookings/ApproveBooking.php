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
use Illuminate\Validation\ValidationException;

class ApproveBooking
{
    public function __construct(private LockVolleyballSession $lock, private RecordBookingActivity $record) {}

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

            $confirmed = $session->confirmedCount();
            if ($confirmed >= min(14, $session->max_capacity)) {
                throw ValidationException::withMessages(['booking' => 'The session is full. Move the request to the waitlist instead.']);
            }
            $needsOverflow = $confirmed >= $session->target_capacity;
            if ($needsOverflow && ! $overflow) {
                throw ValidationException::withMessages(['overflow' => 'The normal target is full. Explicit overflow confirmation is required.']);
            }

            // Earliest eligible means verified and still a group member, not merely a row's position.
            $first = $session->bookings()->where('status', BookingStatus::Waitlisted)
                ->whereHas('user', fn ($query) => $query->whereNotNull('email_verified_at')
                    ->whereHas('memberships', fn ($members) => $members->where('group_id', $session->group_id)))
                ->orderBy('waitlisted_at')->orderBy('id')->first();
            $needsOverride = $first !== null && $first->id !== $booking->id;
            if ($needsOverride && ! $waitlistOverride) {
                throw ValidationException::withMessages(['waitlist_override' => 'An earlier eligible waitlisted player has priority. Explicit override and a reason are required.']);
            }
            $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
            Validator::make(['reason' => $reason], ['reason' => [$needsOverride ? 'required' : 'nullable', 'string', 'max:1000']])->validate();

            $previous = $booking->status;
            $booking->forceFill(['status' => BookingStatus::Approved, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'rejection_reason' => null])->save();
            $this->record->execute($booking, $actor, $previous, $reason, $needsOverflow, $needsOverride);

            return $booking;
        }, attempts: 3);
    }
}
