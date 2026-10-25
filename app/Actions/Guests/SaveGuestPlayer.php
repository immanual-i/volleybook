<?php

namespace App\Actions\Guests;

use App\Models\Group;
use App\Models\GuestPlayer;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class SaveGuestPlayer
{
    /** @param array<string, mixed> $input */
    public function execute(User $actor, Group $group, array $input, ?int $guestId = null): GuestPlayer
    {
        return DB::transaction(function () use ($actor, $group, $input, $guestId) {
            $group = Group::lockForUpdate()->findOrFail($group->id);
            Gate::forUser($actor)->authorize('create', [GuestPlayer::class, $group]);
            $guest = $guestId === null ? new GuestPlayer : $group->guests()->lockForUpdate()->findOrFail($guestId);
            if ($guestId !== null) {
                Gate::forUser($actor)->authorize('update', $guest);
            }
            $input = Arr::only($input, ['name', 'email', 'phone']);
            foreach ($input as $key => $value) {
                if (is_string($value)) {
                    $input[$key] = trim($value) === '' ? null : trim($value);
                }
            }
            $data = Validator::make($input, ['name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:254'], 'phone' => ['nullable', 'string', 'max:40']])->validate();
            if (! $guest->exists) {
                $guest->forceFill(['group_id' => $group->id, 'created_by' => $actor->id]);
            }
            $guest->forceFill($data)->save();

            return $guest;
        }, attempts: 3);
    }
}
