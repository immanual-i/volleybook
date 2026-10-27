<?php

namespace App\Livewire\Bookings;

use App\Actions\Bookings\CancelBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Group;
use App\Models\VolleyballSession;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class MyBookings extends Component
{
    use WithPagination;

    #[Url]
    public string $period = 'upcoming';

    #[Url]
    public string $status = '';

    #[Locked]
    public ?int $selectedId = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['period', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function askCancel(int $bookingId): void
    {
        $booking = Booking::where('user_id', Auth::id())->findOrFail($bookingId);
        Gate::authorize('withdraw', $booking);
        $this->selectedId = $bookingId;
        Flux::modal('cancel-own-booking')->show();
    }

    public function cancelBooking(CancelBooking $cancel): void
    {
        $booking = Booking::where('user_id', Auth::id())->findOrFail($this->selectedId);
        Gate::authorize('withdraw', $booking);
        $cancel->execute(Auth::user(), $booking->session, $booking->id);
        $this->selectedId = null;
        Flux::modal('cancel-own-booking')->close();
        Flux::toast(variant: 'success', text: __('Booking cancelled.'));
    }

    public function render(): View
    {
        $group = Group::defaultGroup();
        $allowed = $group && Gate::allows('view', $group);
        $invalidStatus = $this->status !== '' && BookingStatus::tryFrom($this->status) === null;
        $query = Booking::where('user_id', Auth::id())->with('session.group')
            ->whereHas('session', fn ($query) => $query->where('group_id', $allowed ? $group->id : 0)
                ->publishedHistory()->where('ends_at', $this->period === 'past' ? '<' : '>=', now()))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status));
        if ($invalidStatus) {
            $query->whereRaw('1 = 0');
        }
        $bookings = $query->orderBy(VolleyballSession::select('starts_at')->whereColumn('volleyball_sessions.id', 'bookings.volleyball_session_id'), $this->period === 'past' ? 'desc' : 'asc')->orderBy('id')->paginate(12);

        return view('livewire.bookings.mine', ['bookings' => $bookings, 'hasGroup' => $allowed, 'statuses' => BookingStatus::cases(), 'invalidStatus' => $invalidStatus])->title('My bookings');
    }
}
