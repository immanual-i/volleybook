<?php

namespace App\Actions\Sessions;

use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PublishVolleyballSession
{
    public function execute(User $actor, VolleyballSession $session): VolleyballSession
    {
        return DB::transaction(function () use ($actor, $session) {
            $group = Group::query()->lockForUpdate()->findOrFail($session->group_id);
            $session = $group->volleyballSessions()->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('publish', $session);
            $session->forceFill(['status' => SessionStatus::Published, 'published_at' => now()])->save();

            return $session;
        }, attempts: 3);
    }
}
