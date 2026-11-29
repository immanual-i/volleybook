<?php

namespace App\Events;

use App\Enums\BookingStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class BookingChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingId,
        public readonly int $sessionId,
        public readonly int $groupId,
        public readonly int $playerId,
        public readonly int $actorId,
        public readonly ?BookingStatus $previousStatus,
        public readonly BookingStatus $status,
        public readonly int $activityId,
    ) {}
}
