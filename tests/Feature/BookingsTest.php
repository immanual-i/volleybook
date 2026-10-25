<?php

use App\Actions\Bookings\ApproveBooking;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\MoveBookingToWaitlist;
use App\Actions\Bookings\RejectBooking;
use App\Actions\Bookings\RequestSessionBooking;
use App\Actions\Groups\RemoveGroupMember;
use App\Actions\Sessions\CancelVolleyballSession;
use App\Actions\Sessions\UpdateVolleyballSession;
use App\Enums\BookingStatus;
use App\Enums\GroupRole;
use App\Events\BookingChanged;
use App\Events\WaitlistVacancyAvailable;
use App\Livewire\Bookings\ManageBookings;
use App\Livewire\Bookings\MyBookings;
use App\Models\Booking;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\User;
use App\Models\VolleyballSession;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-25T12:00:00Z'));
    $this->group = Group::factory()->defaultGroup()->create();
    foreach (['admin' => GroupRole::Admin, 'organiser' => GroupRole::Organiser, 'player' => GroupRole::Player, 'second' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
    $this->session = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id, 'created_by' => $this->admin->id]);
});

test('a request starts pending and records its actor without reserving capacity', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    expect($booking->status)->toBe(BookingStatus::Pending)->and($this->session->confirmedCount())->toBe(0)
        ->and($booking->activities()->sole()->actor_id)->toBe($this->player->id);
    $this->actingAs($this->player)->get(route('sessions.show', $this->session))->assertSee('Request pending organiser review')->assertDontSee('Booking confirmed');
});

test('duplicate active requests are prevented by the action and database', function () {
    app(RequestSessionBooking::class)->execute($this->player, $this->session);
    expect(fn () => app(RequestSessionBooking::class)->execute($this->player, $this->session))->toThrow(ValidationException::class);
    Booking::factory()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $this->player->id]);
})->throws(QueryException::class);

test('rejected and cancelled bookings reuse one row and preserve prior transitions', function (string $state) {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    if ($state === 'rejected') {
        app(RejectBooking::class)->execute($this->organiser, $this->session, $booking->id, 'Try another date.');
    } else {
        app(CancelBooking::class)->execute($this->player, $this->session, $booking->id);
    }
    $new = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    expect($new->id)->toBe($booking->id)->and($new->status)->toBe(BookingStatus::Pending)
        ->and($new->rejection_reason)->toBeNull()->and($new->cancelled_at)->toBeNull()
        ->and($new->activities()->count())->toBe(3)->and(Booking::count())->toBe(1);
})->with(['rejected', 'cancelled']);

test('booking requests respect window status membership and verification', function (string $scenario) {
    $actor = $this->player;
    match ($scenario) {
        'not opened' => $this->session->update(['booking_opens_at' => now()->addDay()]),
        'closed' => $this->session->update(['booking_closes_at' => now()]),
        'draft' => $this->session->forceFill(['status' => 'draft'])->save(),
        'cancelled' => $this->session->forceFill(['status' => 'cancelled'])->save(),
        'started' => $this->session->update(['starts_at' => now()]),
        'unverified' => $actor->forceFill(['email_verified_at' => null])->save(),
        'not member' => $this->group->memberships()->where('user_id', $actor->id)->delete(),
        'inactive' => $this->group->update(['is_active' => false]),
    };
    app(RequestSessionBooking::class)->execute($actor, $this->session->fresh());
})->with(['not opened', 'closed', 'draft', 'cancelled', 'started', 'unverified', 'not member', 'inactive'])->throws(AuthorizationException::class);

test('an organiser approves pending requests and only approved records count', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $approved = app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id);
    expect($approved->status)->toBe(BookingStatus::Approved)->and($approved->reviewed_by)->toBe($this->organiser->id)
        ->and($this->session->confirmedCount())->toBe(1);
    $this->actingAs($this->player)->get(route('sessions.show', $this->session))->assertSee('Booking confirmed');
});

test('players cannot approve reject waitlist or administratively cancel another booking', function (string $action) {
    $booking = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    app($action)->execute($this->player, $this->session, $booking->id);
})->with([ApproveBooking::class, RejectBooking::class, MoveBookingToWaitlist::class, CancelBooking::class])->throws(AuthorizationException::class);

test('self-approval is blocked even with all override flags', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->organiser, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id, true, true, 'Cannot bypass self-approval.');
})->throws(AuthorizationException::class);

test('normal target requires deliberate overflow and records the decision', function () {
    Booking::factory()->approved()->count(12)->create(['volleyball_session_id' => $this->session->id]);
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id))->toThrow(ValidationException::class);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id, true);
    expect($this->session->confirmedCount())->toBe(13)->and($booking->activities()->latest('id')->first()->overflow_authorized)->toBeTrue();
});

test('hard capacity cannot be exceeded even with explicit overrides', function () {
    Booking::factory()->approved()->count(14)->create(['volleyball_session_id' => $this->session->id]);
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id, true, true, 'No exception to hard maximum.'))
        ->toThrow(ValidationException::class);
    expect($this->session->confirmedCount())->toBe(14)->and($booking->fresh()->status)->toBe(BookingStatus::Pending);
});

test('waitlist entry order persists and cancellations never auto-promote', function () {
    $first = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $first->id);
    $entered = $first->fresh()->waitlisted_at->toIso8601String();
    $this->travel(1)->seconds();
    $second = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $second->id);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $first->id);
    expect($first->fresh()->waitlisted_at->toIso8601String())->toBe($entered)->and($this->session->confirmedCount())->toBe(0);
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $second->id))->toThrow(ValidationException::class);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $first->id);
    app(CancelBooking::class)->execute($this->player, $this->session, $first->id);
    expect($second->fresh()->status)->toBe(BookingStatus::Waitlisted)->and($this->session->confirmedCount())->toBe(0);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $second->id);
    expect($second->fresh()->status)->toBe(BookingStatus::Approved);
});

test('pending requests cannot bypass an existing waitlist without a reasoned override', function () {
    $first = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $first->id);
    $later = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $later->id))->toThrow(ValidationException::class);
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $later->id, false, true))->toThrow(ValidationException::class);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $later->id, false, true, 'Earlier player asked to remain waiting.');
    $audit = $later->activities()->latest('id')->first();
    expect($audit->waitlist_override)->toBeTrue()->and($audit->reason)->toBe('Earlier player asked to remain waiting.');
});

test('waitlist priority uses entry microseconds rather than original booking creation order', function () {
    $older = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $newer = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    $this->travelTo(CarbonImmutable::parse('2026-10-25T12:00:01.100000Z'));
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $newer->id);
    $this->travelTo(CarbonImmutable::parse('2026-10-25T12:00:01.200000Z'));
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $older->id);
    expect($newer->fresh()->waitlisted_at->format('u'))->toBe('100000');
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $older->id))->toThrow(ValidationException::class);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $newer->id);
    expect($newer->fresh()->status)->toBe(BookingStatus::Approved);
});

test('session lists show real counts and only the current players booking status', function () {
    app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $other = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $other->id);
    $this->actingAs($this->player)->get(route('sessions.index'))->assertOk()
        ->assertSee('1 confirmed')->assertSee('Pending')->assertDontSee('Booking confirmed');
    $this->actingAs($this->second)->get(route('sessions.index'))->assertSee('Booking confirmed');
});

test('an ineligible earlier player does not block the first eligible waitlisted player', function () {
    $first = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $first->id);
    $later = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $later->id);
    $this->player->forceFill(['email_verified_at' => null])->save();
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $later->id);
    expect($later->fresh()->status)->toBe(BookingStatus::Approved);
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $first->id))->toThrow(ValidationException::class);
});

test('approved cancellation deadlines are enforced while pending and waitlisted can withdraw until start', function (string $status) {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    if ($status === 'approved') {
        app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id);
    }
    if ($status === 'waitlisted') {
        app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $booking->id);
    }
    $this->session->update(['cancellation_deadline_at' => now()->subSecond()]);
    if ($status === 'approved') {
        expect(fn () => app(CancelBooking::class)->execute($this->player, $this->session, $booking->id))->toThrow(AuthorizationException::class);
    } else {
        app(CancelBooking::class)->execute($this->player, $this->session, $booking->id);
        expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled);
    }
})->with(['approved', 'pending', 'waitlisted']);

test('administrative cancellation requires a reason and releases a place', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id);
    $this->session->update(['cancellation_deadline_at' => now()->subSecond()]);
    expect(fn () => app(CancelBooking::class)->execute($this->organiser, $this->session, $booking->id))->toThrow(ValidationException::class);
    app(CancelBooking::class)->execute($this->organiser, $this->session, $booking->id, 'Player contacted the organiser.');
    expect($this->session->confirmedCount())->toBe(0)->and($booking->activities()->latest('id')->first()->reason)->toBe('Player contacted the organiser.');
});

test('session cancellation cancels all active bookings and keeps their history', function () {
    $first = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $second = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $first->id);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $second->id);
    app(CancelVolleyballSession::class)->execute($this->admin, $this->session);
    expect($first->fresh()->status)->toBe(BookingStatus::Cancelled)->and($second->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and(Booking::count())->toBe(2)->and($this->session->confirmedCount())->toBe(0);
});

test('capacity cannot be reduced below confirmed bookings', function () {
    Booking::factory()->approved()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    $input = [
        'title' => $this->session->title, 'location_name' => $this->session->location_name,
        'starts_at' => $this->session->starts_at->setTimezone('Europe/London')->format('Y-m-d\TH:i'),
        'ends_at' => $this->session->ends_at->setTimezone('Europe/London')->format('Y-m-d\TH:i'),
        'target_capacity' => 12, 'max_capacity' => 12,
    ];
    expect(fn () => app(UpdateVolleyballSession::class)->execute($this->organiser, $this->session, $input))->toThrow(ValidationException::class);
    expect($this->session->fresh()->max_capacity)->toBe(14);
});

test('active upcoming bookings must be cancelled before membership removal', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $membership = $this->group->memberships()->where('user_id', $this->player->id)->sole();
    expect(fn () => app(RemoveGroupMember::class)->execute($this->admin, $this->group, $membership->id))->toThrow(ValidationException::class);
    app(CancelBooking::class)->execute($this->player, $this->session, $booking->id);
    app(RemoveGroupMember::class)->execute($this->admin, $this->group, $membership->id);
    expect($membership->fresh())->toBeNull();
});

test('booking history prevents destructive account deletion', function () {
    app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $this->actingAs($this->player);
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasErrors('account');
    expect($this->player->fresh())->not->toBeNull();
});

test('booking requests are throttled on the server', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    for ($attempt = 0; $attempt < 4; $attempt++) {
        expect(fn () => app(RequestSessionBooking::class)->execute($this->player, $this->session))->toThrow(ValidationException::class);
    }
    try {
        app(RequestSessionBooking::class)->execute($this->player, $this->session);
    } catch (ValidationException $exception) {
        expect($exception->getMessage())->toContain('Too many booking requests');
    }
    expect(Booking::count())->toBe(1);
});

test('organiser actions cannot target booking IDs from another session', function (string $action) {
    $foreign = Booking::factory()->create();
    $this->actingAs($this->organiser);
    Livewire::test(ManageBookings::class, ['session' => $this->session])->call('openReview', $foreign->id, $action)->assertNotFound();
})->with(['approve', 'reject', 'waitlist', 'cancel']);

test('players cannot open review pages or cancel other users bookings through history', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    $this->actingAs($this->player)->get(route('manage.sessions.bookings', $this->session))->assertForbidden();
    Livewire::test(MyBookings::class)->call('askCancel', $booking->id)->assertNotFound();
});

test('booking history is restricted to current group membership and the signed-in player', function () {
    $own = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $private = VolleyballSession::factory()->published()->create(['title' => 'Other group private game']);
    Booking::factory()->create(['volleyball_session_id' => $private->id, 'user_id' => $this->player->id]);
    $this->actingAs($this->player)->get(route('bookings.mine'))->assertOk()->assertSee($this->session->title)->assertDontSee('Other group private game')->assertDontSee($this->second->email);
});

test('livewire review performs approval and rejects a stale revoked organiser', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $this->actingAs($this->organiser);
    Livewire::test(ManageBookings::class, ['session' => $this->session])->call('openReview', $booking->id, 'approve')->call('review')->assertHasNoErrors();
    expect($booking->fresh()->status)->toBe(BookingStatus::Approved);
    $component = Livewire::test(ManageBookings::class, ['session' => $this->session]);
    $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']);
    $component->call('openReview', $booking->id, 'cancel')->assertForbidden();
});

test('the selected booking identity cannot be changed by the client', function () {
    $this->actingAs($this->organiser);
    Livewire::test(ManageBookings::class, ['session' => $this->session])->set('selectedId', 999);
})->throws(CannotUpdateLockedPropertyException::class);

test('booking events and vacancy events are emitted only after successful outer commit', function () {
    $events = [];
    Event::listen(BookingChanged::class, function ($event) use (&$events) {
        $events[] = $event;
    });
    DB::transaction(function () use (&$events) {
        app(RequestSessionBooking::class)->execute($this->player, $this->session);
        expect($events)->toBeEmpty();
    });
    expect($events)->toHaveCount(1)->and($events[0]->status)->toBe(BookingStatus::Pending);
    try {
        DB::transaction(function () use (&$events) {
            app(RequestSessionBooking::class)->execute($this->second, $this->session);
            throw new RuntimeException('Rollback test');
        });
    } catch (RuntimeException) {
    }
    expect($events)->toHaveCount(1)->and(Booking::count())->toBe(1);
});

test('a confirmed cancellation emits a vacancy event without promoting the waitlist', function () {
    $vacancies = [];
    Event::listen(WaitlistVacancyAvailable::class, function ($event) use (&$vacancies) {
        $vacancies[] = $event;
    });
    $first = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $second = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $first->id);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $second->id);
    app(CancelBooking::class)->execute($this->player, $this->session, $first->id);
    expect($vacancies)->toHaveCount(1)->and($vacancies[0]->sessionId)->toBe($this->session->id)
        ->and($second->fresh()->status)->toBe(BookingStatus::Waitlisted);
});
