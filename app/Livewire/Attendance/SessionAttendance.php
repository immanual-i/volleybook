<?php

namespace App\Livewire\Attendance;

use App\Actions\Attendance\MarkAllPresent;
use App\Actions\Attendance\RecordAttendance;
use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Enums\GuestParticipationStatus;
use App\Models\VolleyballSession;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SessionAttendance extends Component
{
    #[Locked]
    public VolleyballSession $session;

    public function mount(VolleyballSession $session): void
    {
        Gate::authorize('viewAttendance', $session);
        $this->session = $session;
    }

    private function authorizeSession(): void
    {
        $this->session->refresh()->load('group');
        Gate::authorize('viewAttendance', $this->session);
    }

    public function mark(string $kind, int $participantId, string $status, RecordAttendance $record): void
    {
        $this->authorizeSession();
        abort_unless(in_array($kind, ['user', 'guest'], true), 422);
        $record->execute(Auth::user(), $this->session, $kind === 'user' ? $participantId : null, $kind === 'guest' ? $participantId : null, $status);
        $this->resetErrorBag();
        Flux::toast(variant: 'success', text: __('Attendance saved.'));
    }

    public function markAllPresent(MarkAllPresent $mark): void
    {
        $this->authorizeSession();
        $mark->execute(Auth::user(), $this->session);
        $this->resetErrorBag();
        Flux::modal('mark-all-present')->close();
        Flux::toast(variant: 'success', text: __('All confirmed participants marked present.'));
    }

    public function render(): View
    {
        $this->authorizeSession();
        $players = $this->session->bookings()->where('status', BookingStatus::Approved)->with('user')->orderBy('id')->get();
        $guests = $this->session->guestParticipations()->where('status', GuestParticipationStatus::Approved)->with('guest')->orderBy('id')->get();
        $records = $this->session->attendances()->with('marker')->get();

        return view('livewire.attendance.session', ['players' => $players, 'guests' => $guests,
            'userAttendance' => $records->whereNotNull('user_id')->keyBy('user_id'), 'guestAttendance' => $records->whereNotNull('guest_player_id')->keyBy('guest_player_id'),
            'present' => $records->where('status', AttendanceStatus::Present)->count(), 'absent' => $records->where('status', AttendanceStatus::Absent)->count(),
            'unmarked' => $players->count() + $guests->count() - $records->count(),
            'canRecord' => Gate::allows('recordAttendance', $this->session), 'total' => $players->count() + $guests->count(),
        ])->title('Session attendance');
    }
}
