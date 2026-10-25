<?php

namespace App\Actions\Participants;

use App\Enums\BookingStatus;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class EnsureParticipantCapacity
{
    /** @return array{overflow: bool, waitlist_override: bool, reason: ?string} */
    public function execute(VolleyballSession $lockedSession, ?int $bookingId, bool $overflow, bool $waitlistOverride, ?string $reason): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Capacity decisions require the group/session transaction lock.');
        }
        $confirmed = $lockedSession->confirmedCount();
        if ($confirmed >= min(14, $lockedSession->max_capacity)) {
            throw ValidationException::withMessages(['booking' => 'The session is full. Release a place before confirming another participant.']);
        }
        $needsOverflow = $confirmed >= $lockedSession->target_capacity;
        if ($needsOverflow && ! $overflow) {
            throw ValidationException::withMessages(['overflow' => 'The normal target is full. Explicit overflow confirmation is required.']);
        }
        $first = $lockedSession->bookings()->where('status', BookingStatus::Waitlisted)
            ->whereHas('user', fn ($query) => $query->whereNotNull('email_verified_at')
                ->whereHas('memberships', fn ($members) => $members->where('group_id', $lockedSession->group_id)))
            ->orderBy('waitlisted_at')->orderBy('id')->first();
        $needsOverride = $first !== null && $first->id !== $bookingId;
        if ($needsOverride && ! $waitlistOverride) {
            throw ValidationException::withMessages(['waitlist_override' => 'An earlier eligible waitlisted player has priority. Explicit override and a reason are required.']);
        }
        $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
        Validator::make(['reason' => $reason], ['reason' => [$needsOverride ? 'required' : 'nullable', 'string', 'max:1000']])->validate();

        return ['overflow' => $needsOverflow, 'waitlist_override' => $needsOverride, 'reason' => $reason];
    }
}
