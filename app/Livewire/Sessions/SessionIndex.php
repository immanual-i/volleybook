<?php

namespace App\Livewire\Sessions;

use App\Enums\BookingStatus;
use App\Enums\GuestParticipationStatus;
use App\Enums\SessionStatus;
use App\Models\Group;
use Carbon\CarbonImmutable;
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

    public function mount(bool $management = false): void
    {
        $this->management = $management;
        $this->authorizeGroup();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['period', 'date', 'status'], true)) {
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

    public function render(): View
    {
        $group = $this->authorizeGroup();
        $sessions = $group->volleyballSessions()->with([
            'group',
            'bookings' => fn ($query) => $query->where('user_id', Auth::id()),
        ])->withCount(['bookings as approved_bookings_count' => fn ($query) => $query->where('status', BookingStatus::Approved),
            'guestParticipations as approved_guests_count' => fn ($query) => $query->where('status', GuestParticipationStatus::Approved)]);
        if (! $this->management) {
            $sessions->publishedHistory();
        }
        $sessions->where('ends_at', $this->period === 'past' ? '<' : '>=', now());
        if ($this->management && SessionStatus::tryFrom($this->status)) {
            $sessions->where('status', $this->status);
        }
        $invalidDate = Validator::make(['date' => $this->date], ['date' => ['nullable', 'date_format:Y-m-d']])->fails();
        if ($invalidDate) {
            $sessions->whereRaw('1 = 0');
        } elseif ($this->date !== '') {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $this->date, $group->timezone);
            $sessions->where('starts_at', '>=', $start->utc())->where('starts_at', '<', $start->addDay()->utc());
        }

        return view('livewire.sessions.index', [
            'group' => $group,
            'sessions' => $sessions->orderBy('starts_at', $this->period === 'past' ? 'desc' : 'asc')->orderBy('id')->paginate(12),
            'statuses' => SessionStatus::cases(),
            'invalidDate' => $invalidDate,
        ])->title($this->management ? 'Manage sessions' : 'Volleyball sessions');
    }
}
