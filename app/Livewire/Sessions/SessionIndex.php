<?php

namespace App\Livewire\Sessions;

use App\Enums\SessionStatus;
use App\Models\Group;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SessionIndex extends Component
{
    use WithPagination;

    #[Locked]
    public bool $management = false;

    #[Url]
    public string $period = 'upcoming';

    #[Url]
    public string $date = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $series = '';

    #[Url(as: 'view')]
    public string $viewMode = 'list';

    #[Url]
    public string $month = '';

    public function mount(bool $management = false): void
    {
        $this->management = $management;
        $group = $this->authorizeGroup();
        if ($this->month === '') {
            $this->month = now()->setTimezone($group->timezone)->format('Y-m');
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['period', 'date', 'status', 'viewMode', 'month', 'series'], true)) {
            $this->resetPage();
        }
    }

    protected function authorizeGroup(): Group
    {
        $group = Group::defaultGroup();
        abort_unless($group !== null, 404);
        Gate::authorize($this->management ? 'manageSessions' : 'view', $group);

        return $group;
    }

    private function calendarMonth(Group $group): ?CarbonImmutable
    {
        if (Validator::make(['month' => $this->month], ['month' => ['date_format:Y-m', 'regex:/^(19[0-9]{2}|20[0-9]{2}|2100)-(0[1-9]|1[0-2])$/']])->fails()) {
            return null;
        }

        return CarbonImmutable::parse($this->month.'-01 00:00:00', $group->timezone);
    }

    public function changeView(string $view): void
    {
        $this->authorizeGroup();
        abort_unless(in_array($view, ['list', 'calendar'], true), 422);
        $this->viewMode = $view;
        $this->resetPage();
    }

    public function goToMonth(int $offset): void
    {
        $group = $this->authorizeGroup();
        abort_unless(in_array($offset, [-1, 0, 1], true), 422);
        $current = $this->calendarMonth($group) ?? CarbonImmutable::now($group->timezone)->startOfMonth();
        $next = $offset === 0 ? CarbonImmutable::now($group->timezone)->startOfMonth() : $current->addMonths($offset);
        if ($next->year >= 1900 && $next->year <= 2100) {
            $this->month = $next->format('Y-m');
        }
        $this->resetPage();
    }

    public function render(): View
    {
        $group = $this->authorizeGroup();
        $sessions = $group->volleyballSessions()->with([
            'group', 'bookings' => fn ($query) => $query->where('user_id', Auth::id()),
        ])->withParticipantCounts();
        if (! $this->management) {
            $sessions->publishedHistory();
        }
        if ($this->management && SessionStatus::tryFrom($this->status)) {
            $sessions->where('status', $this->status);
        }
        if ($this->management && $this->series !== '') {
            if (ctype_digit($this->series)) {
                $sessions->where('session_series_id', (int) $this->series);
            } else {
                $sessions->whereRaw('1 = 0');
            }
        }
        $isCalendar = $this->viewMode === 'calendar';
        $month = $this->calendarMonth($group);
        $invalidDate = false;
        $days = collect();
        if ($isCalendar) {
            if ($month === null) {
                $sessions->whereRaw('1 = 0');
            } else {
                $sessions->where('starts_at', '>=', $month->utc())->where('starts_at', '<', $month->addMonth()->utc());
                $end = $month->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();
                for ($day = $month->startOfWeek(CarbonInterface::MONDAY); $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
                    $days->push($day);
                }
            }
        } else {
            $sessions->where('ends_at', $this->period === 'past' ? '<' : '>=', now());
            $invalidDate = Validator::make(['date' => $this->date], ['date' => ['nullable', 'date_format:Y-m-d']])->fails();
            if ($invalidDate) {
                $sessions->whereRaw('1 = 0');
            } elseif ($this->date !== '') {
                $start = CarbonImmutable::createFromFormat('!Y-m-d', $this->date, $group->timezone);
                $sessions->where('starts_at', '>=', $start->utc())->where('starts_at', '<', $start->addDay()->utc());
            }
        }
        $sessions->orderBy('starts_at', ! $isCalendar && $this->period === 'past' ? 'desc' : 'asc')->orderBy('id');

        return view('livewire.sessions.index', [
            'group' => $group,
            'sessions' => $isCalendar ? $sessions->get() : $sessions->paginate(12),
            'isCalendar' => $isCalendar, 'calendarMonth' => $month, 'calendarDays' => $days,
            'invalidMonth' => $isCalendar && $month === null, 'today' => now()->setTimezone($group->timezone)->toDateString(),
            'statuses' => SessionStatus::cases(),
            'seriesOptions' => $this->management ? $group->sessionSeries()->orderBy('title')->orderBy('id')->limit(100)->get() : collect(),
            'invalidDate' => $invalidDate,
        ])->title($this->management ? 'Manage sessions' : 'Volleyball sessions');
    }
}
