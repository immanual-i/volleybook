<?php

namespace App\Livewire\Series;

use App\Actions\Series\GenerateRecurringSessions;
use App\Models\Group;
use App\Models\SessionSeries;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class SeriesIndex extends Component
{
    use WithPagination;

    private function group(): Group
    {
        $group = Group::defaultGroup();
        abort_unless($group !== null, 404);
        Gate::authorize('viewAny', [SessionSeries::class, $group]);

        return $group;
    }

    public function mount(): void
    {
        $this->group();
    }

    public function generate(int $seriesId, GenerateRecurringSessions $generate): void
    {
        $series = $this->group()->sessionSeries()->findOrFail($seriesId);
        $report = $generate->execute(Auth::user(), $series);
        $this->resetErrorBag();
        Flux::toast(variant: 'success', text: __(':count new drafts generated. Review any reported clock changes.', ['count' => $report['created']]));
    }

    public function render(): View
    {
        $group = $this->group();

        return view('livewire.series.index', ['group' => $group,
            'seriesList' => $group->sessionSeries()->with(['owner', 'owner.memberships' => fn ($query) => $query->where('group_id', $group->id)])->withCount('sessions')->orderByDesc('id')->paginate(15),
            'weekdays' => [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'],
            'weeks' => max(1, min(12, (int) config('volleyhub.recurrence_weeks', 8))),
        ])->title('Weekly series');
    }
}
