<?php

namespace App\Livewire\Bookings;

use App\Actions\Bookings\ApproveBooking;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\MoveBookingToWaitlist;
use App\Actions\Bookings\RejectBooking;
use App\Enums\BookingStatus;
use App\Models\BookingActivity;
use App\Models\VolleyballSession;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ManageBookings extends Component
{
    use WithPagination;

    #[Locked]
    public VolleyballSession $session;

    #[Locked]
    public ?int $selectedId = null;

    #[Locked]
    public string $decision = '';

    #[Url]
    public string $status = 'pending';

    public bool $overflow = false;

    public bool $waitlistOverride = false;

    public string $reason = '';

    public function mount(VolleyballSession $session): void
    {
        Gate::authorize('manageSessions', $session->group);
        $this->session = $session;
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function openReview(int $bookingId, string $decision): void
    {
        $this->session->refresh()->load('group');
        Gate::authorize('manageSessions', $this->session->group);
        abort_unless(in_array($decision, ['approve', 'reject', 'waitlist', 'cancel'], true), 422);
        $booking = $this->session->bookings()->findOrFail($bookingId)->setRelation('session', $this->session);
        Gate::authorize(match ($decision) {
            'approve' => 'approve', 'cancel' => 'cancel', default => 'review'
        }, $booking);
        $this->reset(['reason', 'overflow', 'waitlistOverride']);
        $this->resetErrorBag();
        $this->selectedId = $bookingId;
        $this->decision = $decision;
        Flux::modal('review-booking')->show();
    }

    public function review(ApproveBooking $approve, RejectBooking $reject, MoveBookingToWaitlist $waitlist, CancelBooking $cancel): void
    {
        $this->session->refresh()->load('group');
        Gate::authorize('manageSessions', $this->session->group);
        abort_if($this->selectedId === null, 404);
        if ($this->decision === 'cancel' && trim($this->reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason for administrative cancellation.']);
        }
        match ($this->decision) {
            'approve' => $approve->execute(Auth::user(), $this->session, $this->selectedId, $this->overflow, $this->waitlistOverride, $this->reason),
            'reject' => $reject->execute(Auth::user(), $this->session, $this->selectedId, $this->reason),
            'waitlist' => $waitlist->execute(Auth::user(), $this->session, $this->selectedId),
            'cancel' => $cancel->execute(Auth::user(), $this->session, $this->selectedId, $this->reason),
            default => abort(422),
        };
        $this->resetErrorBag();
        $this->selectedId = null;
        Flux::modal('review-booking')->close();
        Flux::toast(variant: 'success', text: __('Booking updated.'));
    }

    public function render(): View
    {
        $this->session->refresh()->load('group');
        Gate::authorize('manageSessions', $this->session->group);
        $query = $this->session->bookings()->with(['user', 'user.memberships' => fn ($members) => $members->where('group_id', $this->session->group_id)]);
        if (BookingStatus::tryFrom($this->status)) {
            $query->where('status', $this->status);
        }
        $query->orderBy($this->status === 'waitlisted' ? 'waitlisted_at' : 'created_at')->orderBy('id');

        return view('livewire.bookings.manage', [
            'bookings' => $query->paginate(15),
            'statuses' => BookingStatus::cases(),
            'confirmed' => $this->session->confirmedCount(),
            'pendingCount' => $this->session->bookings()->where('status', BookingStatus::Pending)->count(),
            'waitlistCount' => $this->session->bookings()->where('status', BookingStatus::Waitlisted)->count(),
            'selected' => $this->selectedId ? $this->session->bookings()->with('user')->find($this->selectedId) : null,
            'activities' => BookingActivity::whereHas('booking', fn ($query) => $query->where('volleyball_session_id', $this->session->id))
                ->with(['booking.user', 'actor'])->latest('id')->limit(20)->get(),
        ])->title('Review bookings');
    }
}
