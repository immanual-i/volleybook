<?php

namespace App\Livewire\Guests;

use App\Actions\Guests\AddGuestToSession;
use App\Actions\Guests\SaveGuestPlayer;
use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\GuestPlayer;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class ManageGuests extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $selectedId = null;

    public string $search = '';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $sessionId = '';

    public bool $overflow = false;

    public bool $waitlistOverride = false;

    public string $reason = '';

    private function group(): Group
    {
        $group = Group::defaultGroup();
        abort_unless($group !== null, 404);
        Gate::authorize('viewAny', [GuestPlayer::class, $group]);

        return $group;
    }

    public function mount(): void
    {
        $this->group();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function edit(?int $guestId = null): void
    {
        $group = $this->group();
        $this->reset(['selectedId', 'name', 'email', 'phone', 'sessionId', 'overflow', 'waitlistOverride', 'reason']);
        $this->resetErrorBag();
        if ($guestId !== null) {
            $guest = $group->guests()->findOrFail($guestId);
            $this->selectedId = $guest->id;
            $this->name = $guest->name;
            $this->email = $guest->email ?? '';
            $this->phone = $guest->phone ?? '';
        }
        Flux::modal('guest-details')->show();
    }

    public function save(SaveGuestPlayer $save, AddGuestToSession $add): void
    {
        $group = $this->group();
        $this->validate(['sessionId' => ['nullable', 'integer']]);
        DB::transaction(function () use ($group, $save, $add) {
            $guest = $save->execute(Auth::user(), $group, ['name' => $this->name, 'email' => $this->email, 'phone' => $this->phone], $this->selectedId);
            if ($this->selectedId === null && $this->sessionId !== '') {
                $session = $group->volleyballSessions()->findOrFail((int) $this->sessionId);
                $add->execute(Auth::user(), $session, $guest->id, $this->overflow, $this->waitlistOverride, $this->reason);
            }
        }, attempts: 3);
        $this->resetErrorBag();
        Flux::modal('guest-details')->close();
        Flux::toast(variant: 'success', text: __('Guest saved.'));
    }

    public function render(): View
    {
        $group = $this->group();
        $guests = $group->guests()->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.mb_substr($this->search, 0, 120).'%'))->orderBy('name')->orderBy('id')->paginate(15);

        return view('livewire.guests.manage', ['group' => $group, 'guests' => $guests,
            'selectedSession' => ctype_digit($this->sessionId) ? $group->volleyballSessions()->find((int) $this->sessionId) : null,
            'sessions' => $group->volleyballSessions()->where('status', SessionStatus::Published)->whereNotNull('published_at')->where('starts_at', '>', now())->orderBy('starts_at')->limit(100)->get()])->title('Guest players');
    }
}
