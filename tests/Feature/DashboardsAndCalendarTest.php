<?php

use App\Enums\GroupRole;
use App\Livewire\Bookings\ManageBookings;
use App\Livewire\Bookings\MyBookings;
use App\Livewire\Sessions\SessionIndex;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\SessionParticipantGuest;
use App\Models\User;
use App\Models\VolleyballSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20T12:00:00Z'));
    $this->group = Group::factory()->defaultGroup()->create();
    foreach (['admin' => GroupRole::Admin, 'organiser' => GroupRole::Organiser, 'player' => GroupRole::Player, 'other' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
});

function phaseSixSession(Group $group, string $title, string $start = '2026-11-07T18:00:00Z', array $attributes = []): VolleyballSession
{
    $time = CarbonImmutable::parse($start);

    return VolleyballSession::factory()->published()->create(array_replace(['group_id' => $group->id, 'title' => $title, 'starts_at' => $time, 'ends_at' => $time->addHours(2)], $attributes));
}

test('dashboard counts and cards contain only own visible bookings including ongoing games', function () {
    $approved = phaseSixSession($this->group, 'My confirmed game');
    $pending = phaseSixSession($this->group, 'My pending game');
    $waiting = phaseSixSession($this->group, 'My waiting game');
    $ongoing = phaseSixSession($this->group, 'My ongoing game', '2026-10-20T11:00:00Z');
    foreach ([[$approved, 'approved'], [$pending, 'pending'], [$waiting, 'waitlisted'], [$ongoing, 'approved']] as [$session, $status]) {
        Booking::factory()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id, 'status' => $status]);
    }
    Booking::factory()->approved()->create(['volleyball_session_id' => $pending->id, 'user_id' => $this->other->id]);
    $foreign = phaseSixSession(Group::factory()->create(), 'Foreign secret');
    $draft = phaseSixSession($this->group, 'Draft secret', attributes: ['status' => 'draft', 'published_at' => null]);
    $cancelled = phaseSixSession($this->group, 'Cancelled private', attributes: ['status' => 'cancelled']);
    foreach ([$foreign, $draft, $cancelled] as $session) {
        Booking::factory()->approved()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id]);
    }
    $this->actingAs($this->player)->get(route('dashboard'))->assertOk()->assertSee('My confirmed game')->assertSee('My pending game')->assertSee('My waiting game')->assertSee('On court now')
        ->assertDontSee('Foreign secret')->assertDontSee('Draft secret')->assertDontSee('Cancelled private')->assertDontSee('Organiser overview')
        ->assertViewHas('counts', fn ($counts) => (int) $counts['approved'] === 2 && (int) $counts['pending'] === 1 && (int) $counts['waitlisted'] === 1);
});

test('dashboard next session excludes drafts cancellations ended and foreign sessions and counts guests', function () {
    phaseSixSession($this->group, 'Ended', '2026-10-19T18:00:00Z');
    phaseSixSession($this->group, 'Hidden draft', '2026-10-21T18:00:00Z', ['status' => 'draft', 'published_at' => null]);
    phaseSixSession($this->group, 'Cancelled next', '2026-10-21T18:00:00Z', ['status' => 'cancelled']);
    phaseSixSession(Group::factory()->create(), 'Other next', '2026-10-21T18:00:00Z');
    $next = phaseSixSession($this->group, 'Correct next', '2026-10-22T18:00:00Z');
    Booking::factory()->approved()->create(['volleyball_session_id' => $next->id, 'user_id' => $this->other->id]);
    SessionParticipantGuest::factory()->create(['volleyball_session_id' => $next->id]);
    $this->actingAs($this->player)->get(route('dashboard'))->assertViewHas('nextSession', fn ($session) => $session->id === $next->id)->assertSee('2 confirmed')->assertDontSee('Booking confirmed');
});

test('recent own attendance is scoped and ordered by session date rather than correction time', function () {
    $older = phaseSixSession($this->group, 'Older attendance', '2026-10-01T18:00:00Z');
    $recent = phaseSixSession($this->group, 'Recent attendance', '2026-10-10T18:00:00Z');
    foreach ([$older, $recent] as $session) {
        $booking = Booking::factory()->approved()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id]);
        Attendance::factory()->create(['volleyball_session_id' => $session->id, 'user_id' => $booking->user_id, 'marked_at' => $session->id === $older->id ? now() : now()->subWeek()]);
    }
    $foreign = phaseSixSession(Group::factory()->create(), 'Foreign attendance', '2026-10-15T18:00:00Z');
    Booking::factory()->approved()->create(['volleyball_session_id' => $foreign->id, 'user_id' => $this->player->id]);
    Attendance::factory()->create(['volleyball_session_id' => $foreign->id, 'user_id' => $this->player->id]);
    $private = phaseSixSession($this->group, 'Someone elses attendance', '2026-10-15T18:00:00Z');
    Attendance::factory()->create(['volleyball_session_id' => $private->id]);
    $this->actingAs($this->player)->get(route('dashboard'))->assertSeeInOrder(['Recent attendance', 'Older attendance'])->assertDontSee('Foreign attendance')->assertDontSee('Someone elses attendance');
});

test('dashboard nonmembership revoked membership and inactive group retain private onboarding', function (string $case) {
    $secret = phaseSixSession($this->group, 'Secret session');
    Booking::factory()->approved()->create(['volleyball_session_id' => $secret->id, 'user_id' => $this->player->id]);
    if ($case === 'inactive') {
        $this->group->update(['is_active' => false]);
    } else {
        $this->group->memberships()->where('user_id', $this->player->id)->delete();
    }
    $this->actingAs($this->player)->get(route('dashboard'))->assertSee('Join your volleyball group.')->assertDontSee('Secret session')->assertDontSee($this->group->name);
})->with(['inactive', 'removed']);

test('dashboard empty states do not imply a reservation or attendance', function () {
    $this->actingAs($this->player)->get(route('dashboard'))->assertSee('No published sessions are coming up.')->assertSee('No upcoming confirmed places yet.')
        ->assertSee('No upcoming pending or waitlisted requests.')->assertSee('No attendance has been recorded for you yet.');
});

test('calendar uses group local month boundaries across daylight saving', function (string $month, string $inside, string $outsideBefore, string $outsideAfter, string $offset) {
    phaseSixSession($this->group, 'Inside local month', $inside);
    phaseSixSession($this->group, 'Before local month', $outsideBefore);
    phaseSixSession($this->group, 'After local month', $outsideAfter);
    Livewire::actingAs($this->player)->withQueryParams(['view' => 'calendar', 'month' => $month])->test(SessionIndex::class)
        ->assertSee('Inside local month')->assertDontSee('Before local month')->assertDontSee('After local month')->assertSee($offset);
})->with([
    ['2026-03', '2026-03-31T22:59:00Z', '2026-02-28T23:59:00Z', '2026-03-31T23:00:00Z', 'BST'],
    ['2026-10', '2026-09-30T23:00:00Z', '2026-09-30T22:59:00Z', '2026-11-01T00:00:00Z', 'BST'],
]);

test('calendar shows the repeated autumn hour with its correct offset', function () {
    phaseSixSession($this->group, 'First repeated hour', '2026-10-25T00:30:00Z');
    phaseSixSession($this->group, 'Second repeated hour', '2026-10-25T01:30:00Z');
    Livewire::actingAs($this->player)->test(SessionIndex::class)->set('viewMode', 'calendar')->set('month', '2026-10')->assertSee('01:30 BST')->assertSee('01:30 GMT');
});

test('member calendar never exposes drafts cancelled drafts foreign sessions or another players status', function () {
    $visible = phaseSixSession($this->group, 'Visible calendar');
    Booking::factory()->approved()->create(['volleyball_session_id' => $visible->id, 'user_id' => $this->other->id]);
    $cancelled = phaseSixSession($this->group, 'Published cancellation', attributes: ['status' => 'cancelled']);
    phaseSixSession($this->group, 'Calendar draft', attributes: ['status' => 'draft', 'published_at' => null]);
    phaseSixSession($this->group, 'Cancelled draft secret', attributes: ['status' => 'cancelled', 'published_at' => null]);
    phaseSixSession(Group::factory()->create(), 'Foreign calendar');
    Livewire::actingAs($this->player)->test(SessionIndex::class)->set('viewMode', 'calendar')->set('month', '2026-11')
        ->assertSee('Visible calendar')->assertSee('Published cancellation')->assertDontSee('Calendar draft')->assertDontSee('Cancelled draft secret')->assertDontSee('Foreign calendar')->assertDontSee('Booking confirmed');
});

test('management calendar retains draft status filters without granting player management access', function () {
    phaseSixSession($this->group, 'Organiser draft', attributes: ['status' => 'draft', 'published_at' => null]);
    phaseSixSession($this->group, 'Published game');
    Livewire::actingAs($this->organiser)->test(SessionIndex::class, ['management' => true])->set('viewMode', 'calendar')->set('month', '2026-11')->set('status', 'draft')
        ->assertSee('Organiser draft')->assertDontSee('Published game');
    $this->actingAs($this->player)->get(route('manage.sessions.index', ['view' => 'calendar']))->assertForbidden();
});

test('calendar month navigation resets safely and rejects invalid directions', function () {
    $component = Livewire::actingAs($this->player)->test(SessionIndex::class)->set('viewMode', 'calendar')->set('month', '2026-12')
        ->call('goToMonth', 1)->assertSet('month', '2027-01')->call('goToMonth', -1)->assertSet('month', '2026-12')->call('goToMonth', 0)->assertSet('month', '2026-10')
        ->set('month', '1900-01')->call('goToMonth', -1)->assertSet('month', '1900-01')->set('month', '2100-12')->call('goToMonth', 1)->assertSet('month', '2100-12');
    $component->call('goToMonth', 200)->assertStatus(422);
});

test('invalid month state gives a usable error and this month recovers it', function (string $month) {
    Livewire::actingAs($this->player)->test(SessionIndex::class)->set('viewMode', 'calendar')->set('month', $month)
        ->assertSee('Choose a valid month')->call('goToMonth', 0)->assertSee('October 2026')->assertDontSee('Choose a valid month');
})->with(['bad', '2026-13', '2026-2', '0000-01', '9999-12']);

test('calendar empty state multi-day labels and own pending status are explicit', function () {
    $session = phaseSixSession($this->group, '<script>calendar</script>', '2026-10-31T23:00:00Z', ['ends_at' => CarbonImmutable::parse('2026-11-01T02:00:00Z')]);
    Booking::factory()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id]);
    Livewire::actingAs($this->player)->test(SessionIndex::class)->set('viewMode', 'calendar')->set('month', '2026-10')
        ->assertSee('&lt;script&gt;calendar&lt;/script&gt;', false)->assertSee('Until 1 Nov, 02:00 GMT')->assertSee('Pending')->assertDontSee('Booking confirmed')
        ->set('month', '2026-12')->assertSee('No sessions in this month.');
});

test('calendar recomputes membership before navigation and rendering', function () {
    $component = Livewire::actingAs($this->player)->test(SessionIndex::class)->set('viewMode', 'calendar');
    $this->group->memberships()->where('user_id', $this->player->id)->delete();
    $component->call('goToMonth', 1)->assertForbidden();
});

test('own booking history orders by session date and supports URL filters', function () {
    $late = phaseSixSession($this->group, 'Later upcoming', '2026-11-15T18:00:00Z');
    $early = phaseSixSession($this->group, 'Earlier upcoming', '2026-11-01T18:00:00Z');
    foreach ([$late, $early] as $session) {
        Booking::factory()->approved()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id]);
    }
    $past = phaseSixSession($this->group, 'Past request', '2026-10-01T18:00:00Z');
    Booking::factory()->create(['volleyball_session_id' => $past->id, 'user_id' => $this->player->id]);
    Livewire::actingAs($this->player)->test(MyBookings::class)->assertSeeInOrder(['Earlier upcoming', 'Later upcoming'])->assertDontSee('Past request');
    Livewire::actingAs($this->player)->withQueryParams(['period' => 'past', 'status' => 'pending'])->test(MyBookings::class)->assertSee('Past request')->assertDontSee('Earlier upcoming');
});

test('past booking order follows session time despite a later correction and filters reset pagination', function () {
    foreach (['2026-10-01' => 'Older game', '2026-10-10' => 'Recent game'] as $day => $name) {
        $session = phaseSixSession($this->group, $name, $day.'T18:00:00Z');
        Booking::factory()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id]);
    }
    $component = Livewire::actingAs($this->player)->test(MyBookings::class)->set('period', 'past')->assertSeeInOrder(['Recent game', 'Older game']);
    $component->call('setPage', 2)->set('status', 'approved')->assertSet('paginators.page', 1)->assertSee('No past bookings match these filters.');
    $component->set('status', 'invalid')->assertSee('Choose a valid booking status.');
});

test('organiser overview is restricted to verified current organisers and admins', function (string $identity) {
    $actor = match ($identity) {
        'outsider' => User::factory()->create(), default => $this->{$identity}
    };
    $expected = in_array($identity, ['admin', 'organiser']) ? 200 : 403;
    $this->actingAs($actor)->get(route('manage.overview'))->assertStatus($expected);
})->with(['admin', 'organiser', 'player', 'outsider']);

test('organiser overview authentication verification and revoked access are enforced', function () {
    $this->get(route('manage.overview'))->assertRedirect(route('login'));
    $this->organiser->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->organiser)->get(route('manage.overview'))->assertRedirect(route('verification.notice'));
    $this->organiser->forceFill(['email_verified_at' => now()])->save();
    $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']);
    $this->get(route('manage.overview'))->assertForbidden();
});

test('organiser totals and follow-up queues are scoped and include guest capacity', function () {
    $review = phaseSixSession($this->group, 'Review this game');
    Booking::factory()->create(['volleyball_session_id' => $review->id, 'user_id' => $this->player->id]);
    Booking::factory()->create(['volleyball_session_id' => $review->id, 'user_id' => $this->other->id, 'status' => 'waitlisted']);
    SessionParticipantGuest::factory()->count(13)->create(['volleyball_session_id' => $review->id]);
    phaseSixSession($this->group, 'Future draft', attributes: ['status' => 'draft', 'published_at' => null]);
    $started = phaseSixSession($this->group, 'Attendance needed', '2026-10-19T18:00:00Z');
    Booking::factory()->approved()->create(['volleyball_session_id' => $started->id]);
    $other = phaseSixSession(Group::factory()->create(), 'Foreign review');
    Booking::factory()->count(2)->create(['volleyball_session_id' => $other->id]);
    $this->actingAs($this->organiser)->get(route('manage.overview'))->assertOk()->assertSee('Review this game')->assertSee('13 confirmed / 14 maximum')->assertSee('Attendance needed')->assertDontSee('Foreign review')
        ->assertViewHas('upcomingCount', 1)->assertViewHas('draftCount', 1)->assertViewHas('attendanceCount', 1)->assertViewHas('vacancyCount', 1)
        ->assertViewHas('totals', fn ($totals) => (int) $totals['pending'] === 1 && (int) $totals['waitlisted'] === 1);
    $component = Livewire::actingAs($this->organiser)->withQueryParams(['status' => 'waitlisted'])->test(ManageBookings::class, ['session' => $review]);
    $component->assertSet('status', 'waitlisted');
});

test('waitlist overview excludes full sessions and ineligible waitlists and completed attendance', function () {
    $full = phaseSixSession($this->group, 'Full waitlist');
    Booking::factory()->approved()->count(14)->create(['volleyball_session_id' => $full->id]);
    Booking::factory()->create(['volleyball_session_id' => $full->id, 'user_id' => $this->player->id, 'status' => 'waitlisted']);
    $ineligible = phaseSixSession($this->group, 'Ineligible waitlist');
    Booking::factory()->create(['volleyball_session_id' => $ineligible->id, 'status' => 'waitlisted']);
    $marked = phaseSixSession($this->group, 'Attendance finished', '2026-10-19T18:00:00Z');
    Attendance::factory()->create(['volleyball_session_id' => $marked->id, 'status' => 'absent']);
    $this->actingAs($this->organiser)->get(route('manage.overview'))->assertViewHas('vacancyCount', 0)->assertViewHas('attendanceCount', 0)
        ->assertSee('No eligible waitlist vacancies to review.')->assertDontSee('Full waitlist')->assertDontSee('Ineligible waitlist')->assertDontSee('Attendance finished');
});

test('organiser totals are not truncated by the six-session queue previews', function () {
    foreach (range(1, 8) as $index) {
        $session = phaseSixSession($this->group, 'Review '.$index);
        Booking::factory()->create(['volleyball_session_id' => $session->id]);
    }
    $this->actingAs($this->organiser)->get(route('manage.overview'))->assertViewHas('upcomingCount', 8)
        ->assertViewHas('totals', fn ($totals) => (int) $totals['pending'] === 8)->assertViewHas('reviews', fn ($reviews) => $reviews->count() === 6);
});

test('calendar query growth stays constant as sessions and participants grow', function () {
    phaseSixSession($this->group, 'First game');
    DB::enableQueryLog();
    $this->actingAs($this->player)->get(route('sessions.index', ['view' => 'calendar', 'month' => '2026-11']))->assertOk();
    $firstCount = count(DB::getQueryLog());
    DB::disableQueryLog();
    DB::flushQueryLog();
    foreach (range(1, 8) as $index) {
        $session = phaseSixSession($this->group, 'Extra game '.$index);
        Booking::factory()->approved()->create(['volleyball_session_id' => $session->id]);
        SessionParticipantGuest::factory()->create(['volleyball_session_id' => $session->id]);
    }
    DB::enableQueryLog();
    $this->get(route('sessions.index', ['view' => 'calendar', 'month' => '2026-11']))->assertOk();
    $secondCount = count(DB::getQueryLog());
    DB::disableQueryLog();
    DB::flushQueryLog();
    expect($secondCount)->toBeLessThanOrEqual($firstCount + 2);
});

test('own booking history eager loading avoids per-row permission and relationship queries', function () {
    $session = phaseSixSession($this->group, 'One booking');
    Booking::factory()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id]);
    DB::enableQueryLog();
    $this->actingAs($this->player)->get(route('bookings.mine'))->assertOk();
    $firstCount = count(DB::getQueryLog());
    DB::disableQueryLog();
    DB::flushQueryLog();
    foreach (range(1, 8) as $index) {
        $session = phaseSixSession($this->group, 'Own extra '.$index);
        Booking::factory()->create(['volleyball_session_id' => $session->id, 'user_id' => $this->player->id]);
    }
    DB::enableQueryLog();
    $this->get(route('bookings.mine'))->assertOk();
    $secondCount = count(DB::getQueryLog());
    DB::disableQueryLog();
    DB::flushQueryLog();
    expect($secondCount)->toBeLessThanOrEqual($firstCount + 2);
});
