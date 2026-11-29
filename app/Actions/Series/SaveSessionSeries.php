<?php

namespace App\Actions\Series;

use App\Models\Group;
use App\Models\SessionSeries;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class SaveSessionSeries
{
    /** @param array<string, mixed> $input */
    public function execute(User $actor, Group $group, array $input, ?int $seriesId = null): SessionSeries
    {
        return DB::transaction(function () use ($actor, $group, $input, $seriesId) {
            $group = Group::lockForUpdate()->findOrFail($group->id);
            $actor = User::findOrFail($actor->id);
            Gate::forUser($actor)->authorize('create', [SessionSeries::class, $group]);
            $series = $seriesId === null ? new SessionSeries : $group->sessionSeries()->lockForUpdate()->findOrFail($seriesId);
            if ($seriesId !== null) {
                Gate::forUser($actor)->authorize('update', $series);
            }
            $input = Arr::only($input, ['title', 'description', 'location_name', 'location_address', 'weekday', 'local_start_time', 'duration_minutes', 'starts_on', 'ends_on', 'target_capacity', 'max_capacity', 'is_active']);
            foreach ($input as $key => $value) {
                if (is_string($value)) {
                    $input[$key] = trim($value) === '' ? null : trim($value);
                }
            }
            $input += ['description' => null, 'location_address' => null, 'ends_on' => null, 'target_capacity' => 12, 'max_capacity' => 14, 'is_active' => true, 'duration_minutes' => 120];
            $data = Validator::make($input, [
                'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:10000'],
                'location_name' => ['required', 'string', 'max:255'], 'location_address' => ['nullable', 'string', 'max:500'],
                'weekday' => ['required', 'integer', 'between:1,7'], 'local_start_time' => ['required', 'date_format:H:i'],
                'duration_minutes' => ['required', 'integer', 'between:15,1440'],
                'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2100-12-31'],
                'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:2100-12-31'],
                'target_capacity' => ['required', 'integer', 'between:1,14', 'lte:max_capacity'], 'max_capacity' => ['required', 'integer', 'between:1,14'],
                'is_active' => ['required', 'boolean'],
            ])->validate();
            if (! $series->exists) {
                $series->forceFill(['group_id' => $group->id, 'created_by' => $actor->id, 'timezone' => $group->timezone]);
            }
            $series->forceFill([...$data, 'generation_owner_id' => $actor->id])->save();

            return $series;
        }, attempts: 3);
    }
}
