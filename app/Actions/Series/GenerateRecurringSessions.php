<?php

namespace App\Actions\Series;

use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\SessionSeries;
use App\Models\User;
use App\Models\VolleyballSession;
use App\Support\LocalDateTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GenerateRecurringSessions
{
    /** @return array{created: int, existing: int, skipped: list<array{date: string, reason: string}>, window_ends_on: string} */
    public function execute(User $actor, SessionSeries $series): array
    {
        return DB::transaction(function () use ($actor, $series) {
            $group = Group::lockForUpdate()->findOrFail($series->group_id);
            $series = $group->sessionSeries()->lockForUpdate()->findOrFail($series->id)->setRelation('group', $group);
            $actor = User::findOrFail($actor->id);
            Gate::forUser($actor)->authorize('generate', $series);
            $now = CarbonImmutable::now($series->timezone);
            $end = $now->addWeeks(max(1, min(12, (int) config('volleyhub.recurrence_weeks', 8))));
            $first = max($now->toDateString(), $series->starts_on->format('Y-m-d'));
            $date = CarbonImmutable::parse($first.' 12:00:00', $series->timezone)->startOfDay();
            $date = $date->addDays(($series->weekday - $date->isoWeekday() + 7) % 7);
            $report = ['created' => 0, 'existing' => 0, 'skipped' => [], 'window_ends_on' => $end->toDateString()];
            for (; $date->toDateString() <= $end->toDateString(); $date = $date->addWeek()) {
                if ($series->ends_on && $date->toDateString() > $series->ends_on->format('Y-m-d')) {
                    break;
                }
                $week = $date->startOfWeek(CarbonInterface::MONDAY)->toDateString();
                if ($series->sessions()->whereDate('occurrence_week', $week)->exists()) {
                    $report['existing']++;

                    continue;
                }
                try {
                    $start = LocalDateTime::parse($date->toDateString().'T'.substr($series->local_start_time, 0, 5), $series->timezone, 'local_start_time');
                } catch (ValidationException $exception) {
                    $report['skipped'][] = ['date' => $date->toDateString(), 'reason' => $exception->validator->errors()->first('local_start_time')];

                    continue;
                }
                if ($start->lessThanOrEqualTo($now) || $start->greaterThan($end)) {
                    continue;
                }
                $session = new VolleyballSession;
                $session->forceFill(['group_id' => $group->id, 'session_series_id' => $series->id, 'occurrence_week' => $week,
                    'created_by' => $actor->id, 'title' => $series->title, 'description' => $series->description,
                    'location_name' => $series->location_name, 'location_address' => $series->location_address,
                    'starts_at' => $start, 'ends_at' => $start->addMinutes($series->duration_minutes),
                    'target_capacity' => $series->target_capacity, 'max_capacity' => $series->max_capacity,
                    'cancellation_deadline_at' => $start->subHours(max(0, (int) config('volleyhub.cancellation_deadline_hours'))), 'status' => SessionStatus::Draft])->save();
                $report['created']++;
            }
            $series->forceFill(['last_generated_at' => now(), 'generation_report' => $report])->save();

            return $report;
        }, attempts: 3);
    }
}
