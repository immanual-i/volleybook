<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class SessionCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<int> $playerIds */
    public function __construct(public readonly int $sessionId, public readonly int $groupId, public readonly array $playerIds) {}
}
