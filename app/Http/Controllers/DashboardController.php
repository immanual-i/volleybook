<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\SessionStatus;
use App\Models\Group;
use App\Models\VolleyballSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $group = Group::defaultGroup();
        $user = $request->user();
        $membership = $group && Gate::allows('view', $group)
            ? $group->memberships()->where('user_id', $user->id)->first() : null;
        if (! $membership) {
            return view('dashboard', ['group' => null, 'membership' => null]);
        }

        $upcoming = $user->bookings()->whereHas('session', fn ($query) => $query->where('group_id', $group->id)
            ->where('status', SessionStatus::Published)->whereNotNull('published_at')->where('ends_at', '>=', now()));
        $counts = (clone $upcoming)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $ordered = (clone $upcoming)->with('session.group')->orderBy(VolleyballSession::select('starts_at')->whereColumn('volleyball_sessions.id', 'bookings.volleyball_session_id'))->orderBy('id');
        $nextSession = $group->volleyballSessions()->where('status', SessionStatus::Published)->whereNotNull('published_at')->where('ends_at', '>', now())
            ->with(['group', 'bookings' => fn ($query) => $query->where('user_id', $user->id)])->withParticipantCounts()->orderBy('starts_at')->orderBy('id')->first();
        $attendance = $user->attendances()->whereHas('session', fn ($query) => $query->where('group_id', $group->id)->publishedHistory()
            ->whereIn('status', [SessionStatus::Published, SessionStatus::Completed])->where('starts_at', '<=', now()))
            ->with('session.group')->orderByDesc(VolleyballSession::select('starts_at')->whereColumn('volleyball_sessions.id', 'attendances.volleyball_session_id'))
            ->orderByDesc('id')->limit(5)->get();

        return view('dashboard', ['group' => $group, 'membership' => $membership, 'counts' => $counts,
            'confirmedBookings' => (clone $ordered)->where('status', BookingStatus::Approved)->limit(3)->get(),
            'requests' => (clone $ordered)->whereIn('status', [BookingStatus::Pending, BookingStatus::Waitlisted])->limit(5)->get(),
            'nextSession' => $nextSession, 'attendance' => $attendance]);
    }
}
