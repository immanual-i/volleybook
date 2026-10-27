<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\SessionStatus;
use App\Models\Booking;
use App\Models\Group;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class OrganiserOverviewController extends Controller
{
    public function __invoke(): View
    {
        $group = Group::defaultGroup();
        abort_unless($group !== null, 404);
        Gate::authorize('manageSessions', $group);
        $future = $group->volleyballSessions()->where('status', SessionStatus::Published)->whereNotNull('published_at')->where('starts_at', '>', now());
        $requests = Booking::whereHas('session', fn ($query) => $query->where('group_id', $group->id)->where('status', SessionStatus::Published)
            ->whereNotNull('published_at')->where('starts_at', '>', now()));
        $totals = $requests->whereIn('status', [BookingStatus::Pending, BookingStatus::Waitlisted])->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $vacancies = (clone $future)->hasConfirmedVacancy()->whereHas('bookings', fn ($query) => $query->where('status', BookingStatus::Waitlisted)
            ->whereHas('user', fn ($users) => $users->whereNotNull('email_verified_at')->whereHas('memberships', fn ($members) => $members->where('group_id', $group->id))));
        $attendance = $group->volleyballSessions()->whereIn('status', [SessionStatus::Published, SessionStatus::Completed])->whereNotNull('published_at')
            ->where('starts_at', '<=', now())->needsAttendance();

        return view('manage.overview', ['group' => $group, 'totals' => $totals,
            'upcomingCount' => (clone $future)->count(),
            'draftCount' => $group->volleyballSessions()->where('status', SessionStatus::Draft)->where('starts_at', '>', now())->count(),
            'attendanceCount' => (clone $attendance)->count(), 'vacancyCount' => (clone $vacancies)->count(),
            'reviews' => (clone $future)->whereHas('bookings', fn ($query) => $query->where('status', BookingStatus::Pending))->with('group')->withReviewCounts()->orderBy('starts_at')->orderBy('id')->limit(6)->get(),
            'vacancies' => $vacancies->with('group')->withReviewCounts()->orderBy('starts_at')->orderBy('id')->limit(6)->get(),
            'attendanceSessions' => $attendance->with('group')->withReviewCounts()->orderByDesc('starts_at')->orderByDesc('id')->limit(6)->get(),
        ]);
    }
}
