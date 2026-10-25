<?php

namespace App\Actions\Sessions;

use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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
            $session->fill($this->details->execute($group, $input))->save();

            return $session;
        }, attempts: 3);
    }
}
