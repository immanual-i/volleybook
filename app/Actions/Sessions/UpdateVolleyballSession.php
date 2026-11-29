<?php

namespace App\Actions\Sessions;

use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateVolleyballSession
{
    public function __construct(private ValidateSessionDetails $details) {}

    /** @param array<string, mixed> $input */
    public function execute(User $actor, VolleyballSession $session, array $input): VolleyballSession
    {
        return DB::transaction(function () use ($actor, $session, $input) {
            $group = Group::query()->lockForUpdate()->findOrFail($session->group_id);
            $session = $group->volleyballSessions()->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('update', $session);
            $details = $this->details->execute($group, $input, $session);
            if ($details['max_capacity'] < $session->confirmedCount()) {
                throw ValidationException::withMessages(['max_capacity' => 'The maximum cannot be reduced below the current confirmed participant count.']);
            }
            $session->fill($details)->save();

            return $session;
        }, attempts: 3);
    }
}
