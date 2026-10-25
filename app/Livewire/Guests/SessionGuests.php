<?php

namespace App\Livewire\Guests;

use App\Actions\Guests\AddGuestToSession;
use App\Actions\Guests\CancelGuestParticipation;
use App\Enums\SessionStatus;
use App\Models\GuestParticipationActivity;
use App\Models\VolleyballSession;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class SessionGuests extends Component
{
    use WithPagination;

    #[Locked]
    public VolleyballSession $session;

    #[Locked]
    public ?int $selectedId = null;

    public string $guestId = '';

    public string $search = '';

    public bool $overflow = false;

    public bool $waitlistOverride = false;

    public string $reason = '';

    public string $cancellationReason = '';

    public function mount(VolleyballSession $session): void
    {
        Gate::authorize('manageSessions', $session->group);
        $this->session = $session;
    }

    private function authorizeSession(): void
    {
        $this->session->refresh()->load('group');
        Gate::authorize('manageSessions', $this->session->group);
    }

    public function updatedSearch(): void
    {
        $this->guestId = '';
    }

    public function add(AddGuestToSession $add): void
    {
        $this->authorizeSession();
        $this->validate(['guestId' => ['required', 'integer']]);
        $add->execute(Auth::user(), $this->session, (int) $this->guestId, $this->overflow, $this->waitlistOverride, $this->reason);
        $this->reset(['guestId', 'overflow', 'waitlistOverride', 'reason']);
        $this->resetErrorBag();
        Flux::toast(variant: 'success', text: __('Guest place confirmed.'));
    }

    public function askCancel(int $participationId): void
    {
        $this->authorizeSession();
        $participation = $this->session->guestParticipations()->findOrFail($participationId)->setRelation('session', $this->session);
        Gate::authorize('cancel', $participation);
        $this->selectedId = $participationId;
        $this->cancellationReason = '';
        $this->resetErrorBag();
        Flux::modal('cancel-guest')->show();
    }

    public function cancel(CancelGuestParticipation $cancel): void
    {
        $this->authorizeSession();
        abort_if($this->selectedId === null, 404);
        $cancel->execute(Auth::user(), $this->session, $this->selectedId, $this->cancellationReason);
        $this->selectedId = null;
        $this->resetErrorBag();
        Flux::modal('cancel-guest')->close();
        Flux::toast(variant: 'success', text: __('Guest participation cancelled.'));
    }

    public function render(): View
    {
        $this->authorizeSession();

        return view('livewire.guests.session', [
            'confirmed' => $this->session->confirmedCount(),
            'canAdd' => $this->session->status === SessionStatus::Published && $this->session->starts_at->isFuture(),
            'guests' => $this->session->group->guests()->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.mb_substr($this->search, 0, 120).'%'))->orderBy('name')->orderBy('id')->limit(100)->get(),
            'participations' => $this->session->guestParticipations()->with('guest')->orderBy('id')->paginate(15),
            'selected' => $this->selectedId ? $this->session->guestParticipations()->with('guest')->find($this->selectedId) : null,
            'activities' => GuestParticipationActivity::whereHas('participation', fn ($query) => $query->where('volleyball_session_id', $this->session->id))->with(['participation.guest', 'actor'])->latest('id')->limit(20)->get(),
        ])->title('Session guests');
    }
}
