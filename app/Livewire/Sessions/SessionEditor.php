<?php

namespace App\Livewire\Sessions;

use App\Actions\Sessions\CreateVolleyballSession;
use App\Actions\Sessions\UpdateVolleyballSession;
use App\Models\Group;
use App\Models\VolleyballSession;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SessionEditor extends Component
{
    #[Locked]
    public ?VolleyballSession $session = null;

    public string $title = '';

    public string $description = '';

    public string $location_name = '';

    public string $location_address = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public int|string $target_capacity = 12;

    public int|string $max_capacity = 14;

    public string $booking_opens_at = '';

    public string $booking_closes_at = '';

    public string $cancellation_deadline_at = '';

    public function mount(?VolleyballSession $session = null): void
    {
        if ($session?->exists) {
            Gate::authorize('update', $session);
            $this->session = $session;
            foreach (['title', 'description', 'location_name', 'location_address', 'target_capacity', 'max_capacity'] as $field) {
                $this->{$field} = $session->{$field} ?? '';
            }
            foreach (['starts_at', 'ends_at', 'booking_opens_at', 'booking_closes_at', 'cancellation_deadline_at'] as $field) {
                $this->{$field} = $session->{$field}?->setTimezone($session->group->timezone)->format('Y-m-d\TH:i') ?? '';
            }
        } else {
            $group = Group::defaultGroup();
            abort_unless($group !== null, 404);
            Gate::authorize('create', [VolleyballSession::class, $group]);
        }
    }

    public function save(CreateVolleyballSession $create, UpdateVolleyballSession $update): void
    {
        $input = $this->only(['title', 'description', 'location_name', 'location_address', 'starts_at', 'ends_at', 'target_capacity', 'max_capacity', 'booking_opens_at', 'booking_closes_at', 'cancellation_deadline_at']);
        if ($this->session) {
            $session = $update->execute(Auth::user(), $this->session, $input);
        } else {
            $group = Group::defaultGroup();
            abort_unless($group !== null, 404);
            $session = $create->execute(Auth::user(), $group, $input);
        }
        $this->resetErrorBag();
        session()->flash('session-message', $this->session ? __('Session updated.') : __('Draft created. Review it, then publish when ready.'));
        $this->redirectRoute('sessions.show', ['session' => $session], navigate: true);
    }

    public function render(): View
    {
        if ($this->session) {
            $this->session->refresh()->load('group');
            Gate::authorize('update', $this->session);
            $group = $this->session->group;
        } else {
            $group = Group::defaultGroup();
            abort_unless($group !== null, 404);
            Gate::authorize('create', [VolleyballSession::class, $group]);
        }

        return view('livewire.sessions.editor', ['group' => $group])->title($this->session ? 'Edit session' : 'Create session');
    }
}
