<?php

namespace App\Livewire\Series;

use App\Actions\Series\GenerateRecurringSessions;
use App\Actions\Series\SaveSessionSeries;
use App\Models\Group;
use App\Models\SessionSeries;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SeriesEditor extends Component
{
    #[Locked]
    public ?SessionSeries $series = null;

    public string $title = '';

    public string $description = '';

    public string $location_name = '';

    public string $location_address = '';

    public int|string $weekday = 6;

    public string $local_start_time = '18:00';

    public int|string $duration_minutes = 120;

    public string $starts_on = '';

    public string $ends_on = '';

    public int|string $target_capacity = 12;

    public int|string $max_capacity = 14;

    public bool $is_active = true;

    private function group(): Group
    {
        if ($this->series) {
            $this->series->refresh()->load('group');
            Gate::authorize('update', $this->series);

            return $this->series->group;
        }
        $group = Group::defaultGroup();
        abort_unless($group !== null, 404);
        Gate::authorize('create', [SessionSeries::class, $group]);

        return $group;
    }

    public function mount(?SessionSeries $series = null): void
    {
        if ($series?->exists) {
            $this->series = $series;
            $this->group();
            foreach (['title', 'description', 'location_name', 'location_address', 'weekday', 'duration_minutes', 'target_capacity', 'max_capacity'] as $field) {
                $this->{$field} = $series->{$field} ?? '';
            }
            $this->is_active = $series->is_active;
            $this->local_start_time = substr($series->local_start_time, 0, 5);
            $this->starts_on = $series->starts_on->format('Y-m-d');
            $this->ends_on = $series->ends_on?->format('Y-m-d') ?? '';
        } else {
            $group = $this->group();
            $this->starts_on = now()->setTimezone($group->timezone)->toDateString();
        }
    }

    public function save(SaveSessionSeries $save, GenerateRecurringSessions $generate): void
    {
        $group = $this->group();
        $created = DB::transaction(function () use ($save, $generate, $group) {
            $series = $save->execute(Auth::user(), $group, $this->only(['title', 'description', 'location_name', 'location_address', 'weekday', 'local_start_time', 'duration_minutes', 'starts_on', 'ends_on', 'target_capacity', 'max_capacity', 'is_active']), $this->series?->id);

            return $series->is_active ? $generate->execute(Auth::user(), $series)['created'] : 0;
        }, attempts: 3);
        session()->flash('series-message', __('Series saved. :count new private drafts created.', ['count' => $created]));
        $this->redirectRoute('manage.series.index', navigate: true);
    }

    public function render(): View
    {
        $group = $this->group();

        return view('livewire.series.editor', ['group' => $group, 'timezone' => $this->series === null ? $group->timezone : $this->series->timezone,
            'weekdays' => [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'],
        ])->title($this->series ? 'Edit weekly series' : 'Create weekly series');
    }
}
