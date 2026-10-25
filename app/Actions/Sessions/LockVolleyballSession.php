<?php

namespace App\Actions\Sessions;

use App\Models\Group;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use LogicException;

class LockVolleyballSession
{
    public function execute(VolleyballSession $session): VolleyballSession
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Session locks must be acquired inside a transaction.');
        }

        $group = Group::query()->lockForUpdate()->findOrFail($session->group_id);

        return $group->volleyballSessions()->lockForUpdate()->findOrFail($session->id)->setRelation('group', $group);
    }
}
