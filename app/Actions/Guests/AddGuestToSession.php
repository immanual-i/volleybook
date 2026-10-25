<?php

namespace App\Actions\Guests;

use App\Actions\Participants\EnsureParticipantCapacity;
use App\Actions\Sessions\LockVolleyballSession;
use App\Enums\GuestParticipationStatus;
use App\Models\GuestPlayer;
use App\Models\SessionParticipantGuest;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AddGuestToSession
{
    public function __construct(private LockVolleyballSession $lock, private EnsureParticipantCapacity $capacity, private RecordGuestParticipationActivity $record) {}

    public function execute(User $actor, VolleyballSession $session, int $guestId, bool $overflow = false, bool $waitlistOverride = false, ?string $reason = null): SessionParticipantGuest
    {
        return DB::transaction(function () use ($actor, $session, $guestId, $overflow, $waitlistOverride, $reason) {
            $session = $this->lock->execute($session);
            Gate::forUser($actor)->authorize('manageSessions', $session->group);
            $guest = GuestPlayer::where('group_id', $session->group_id)->findOrFail($guestId);
            Gate::forUser($actor)->authorize('addToSession', [$guest, $session]);
            $participation = $session->guestParticipations()->where('guest_player_id', $guest->id)->lockForUpdate()->first();
            if ($participation?->status === GuestParticipationStatus::Approved) {
                throw ValidationException::withMessages(['guest' => 'This guest already has a confirmed place in this session.']);
            }
            $decision = $this->capacity->execute($session, null, $overflow, $waitlistOverride, $reason);
            $previous = $participation?->status;
            $participation ??= new SessionParticipantGuest;
            $participation->forceFill(['volleyball_session_id' => $session->id, 'guest_player_id' => $guest->id, 'status' => GuestParticipationStatus::Approved, 'added_by' => $actor->id, 'cancelled_at' => null])->save();
            $participation->setRelation('session', $session);
            $this->record->execute($participation, $actor, $previous, $decision['reason'], $decision['overflow'], $decision['waitlist_override']);

            return $participation;
        }, attempts: 3);
    }
}
