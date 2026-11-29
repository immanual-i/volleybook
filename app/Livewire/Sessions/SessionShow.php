<?php

namespace App\Livewire\Sessions;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\RequestSessionBooking;
use App\Actions\Sessions\CancelVolleyballSession;
use App\Actions\Sessions\PublishVolleyballSession;
use App\Enums\BookingStatus;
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

    public function requestBooking(RequestSessionBooking $request): void
    {
        $request->execute(Auth::user(), $this->session);
        $this->resetErrorBag();
        Flux::toast(variant: 'success', text: __('Request sent. Your place is pending organiser approval.'));
    }

    public function withdrawBooking(CancelBooking $cancel): void
    {
        $booking = $this->session->bookings()->where('user_id', Auth::id())->firstOrFail();
        Gate::authorize('withdraw', $booking);
        $cancel->execute(Auth::user(), $this->session, $booking->id);
        Flux::modal('withdraw-booking')->close();
        $this->resetErrorBag();
        Flux::toast(variant: 'success', text: __('Your booking has been cancelled.'));
    }

    public function render(): View
    {
        $this->session->refresh()->load(['group', 'creator', 'series']);
        Gate::authorize('view', $this->session);

        return view('livewire.sessions.show', [
            'ownBooking' => $this->session->bookings()->where('user_id', Auth::id())->first(),
            'confirmed' => $this->session->confirmedCount(),
            'pendingCount' => $this->session->bookings()->where('status', BookingStatus::Pending)->count(),
            'waitlistCount' => $this->session->bookings()->where('status', BookingStatus::Waitlisted)->count(),
        ])->title($this->session->title);
    }
}
