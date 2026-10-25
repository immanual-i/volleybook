<?php

namespace App\Livewire\Sessions;

use App\Actions\Sessions\CancelVolleyballSession;
use App\Actions\Sessions\PublishVolleyballSession;
use App\Models\VolleyballSession;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SessionShow extends Component
{
    #[Locked]
    public VolleyballSession $session;

    public function mount(VolleyballSession $session): void
    {
        Gate::authorize('view', $session);
        $this->session = $session;
    }

    public function publish(PublishVolleyballSession $publish): void
    {
        $this->session = $publish->execute(Auth::user(), $this->session);
        Flux::modal('publish-session')->close();
        Flux::toast(variant: 'success', text: __('Session published. Group members can now view it.'));
    }

    public function cancel(CancelVolleyballSession $cancel): void
    {
        $this->session = $cancel->execute(Auth::user(), $this->session);
        Flux::modal('cancel-session')->close();
        Flux::toast(variant: 'success', text: __('Session cancelled.'));
    }

    public function render(): View
    {
        $this->session->refresh()->load(['group', 'creator']);
        Gate::authorize('view', $this->session);

        return view('livewire.sessions.show')->title($this->session->title);
    }
}
