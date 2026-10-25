<?php

namespace App\Events;

use App\Enums\GuestParticipationStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class GuestParticipationChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $participationId, public readonly int $sessionId, public readonly int $groupId, public readonly int $guestId, public readonly int $actorId, public readonly ?GuestParticipationStatus $previousStatus, public readonly GuestParticipationStatus $status) {}
}
