<?php

namespace App\Actions\Sessions;

use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateVolleyballSession
{
    public function __construct(private ValidateSessionDetails $details) {}

    /** @param array<string, mixed> $input */
    public function execute(User $actor, Group $group, array $input): VolleyballSession
    {
        return DB::transaction(function () use ($actor, $group, $input) {
            $group = Group::query()->lockForUpdate()->findOrFail($group->id);
            Gate::forUser($actor)->authorize('create', [VolleyballSession::class, $group]);
            $session = new VolleyballSession($this->details->execute($group, $input));
            $session->forceFill(['created_by' => $actor->id, 'status' => SessionStatus::Draft]);
            $group->volleyballSessions()->save($session);

            return $session;
        }, attempts: 3);
    }
}
