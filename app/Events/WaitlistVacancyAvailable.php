<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class WaitlistVacancyAvailable implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $sessionId, public readonly int $groupId) {}
}
