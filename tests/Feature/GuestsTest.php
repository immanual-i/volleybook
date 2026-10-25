<?php

use App\Actions\Accounts\DeleteAccount;
use App\Actions\Bookings\ApproveBooking;
use App\Actions\Bookings\MoveBookingToWaitlist;
use App\Actions\Bookings\RequestSessionBooking;
use App\Actions\Guests\AddGuestToSession;
use App\Actions\Guests\SaveGuestPlayer;
use App\Actions\Sessions\UpdateVolleyballSession;
use App\Enums\BookingStatus;
use App\Enums\GroupRole;
use App\Enums\GuestParticipationStatus;
use App\Events\GuestParticipationChanged;
use App\Livewire\Guests\ManageGuests;
use App\Livewire\Guests\SessionGuests;
use App\Models\Booking;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\GuestPlayer;
use App\Models\SessionParticipantGuest;
use App\Models\User;
use App\Models\VolleyballSession;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-25T12:00:00Z'));
    $this->group = Group::factory()->defaultGroup()->create();
    foreach (['admin' => GroupRole::Admin, 'organiser' => GroupRole::Organiser, 'player' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
    $this->session = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id, 'created_by' => $this->admin->id]);
    $this->guest = GuestPlayer::factory()->create(['group_id' => $this->group->id, 'created_by' => $this->admin->id]);
});

test('organisers create and correct optional guest details with trusted group and actor', function () {
    $guest = app(SaveGuestPlayer::class)->execute($this->organiser, $this->group, ['name' => '  Guest Example ', 'email' => '', 'phone' => '', 'group_id' => 999, 'created_by' => $this->player->id]);
    expect($guest->name)->toBe('Guest Example')->and($guest->email)->toBeNull()->and($guest->phone)->toBeNull()
        ->and($guest->group_id)->toBe($this->group->id)->and($guest->created_by)->toBe($this->organiser->id);
    app(SaveGuestPlayer::class)->execute($this->admin, $this->group, ['name' => 'Corrected', 'email' => 'guest@example.com', 'phone' => '+44 1234'], $guest->id);
    expect($guest->fresh()->name)->toBe('Corrected')->and($guest->fresh()->created_by)->toBe($this->organiser->id);
});

test('invalid guest contact details are rejected', function (array $data) {
    app(SaveGuestPlayer::class)->execute($this->organiser, $this->group, $data);
})->with([[['name' => '']], [['name' => str_repeat('a', 121)]], [['name' => 'Guest', 'email' => 'bad']], [['name' => 'Guest', 'phone' => str_repeat('1', 41)]]])->throws(ValidationException::class);

test('guest directory and mutations deny players outsiders unverified and revoked organisers', function (string $identity) {
    $actor = match ($identity) {
        'outsider' => User::factory()->create(), default => $this->{$identity === 'revoked' || $identity === 'unverified' ? 'organiser' : $identity}
    };
    if ($identity === 'revoked') {
        $this->group->memberships()->where('user_id', $actor->id)->update(['role' => GroupRole::Player]);
    }
    if ($identity === 'unverified') {
        $actor->forceFill(['email_verified_at' => null])->save();
    }
    expect(fn () => app(SaveGuestPlayer::class)->execute($actor, $this->group, ['name' => 'Denied']))->toThrow(AuthorizationException::class);
    expect(fn () => app(AddGuestToSession::class)->execute($actor, $this->session, $this->guest->id))->toThrow(AuthorizationException::class);
    if ($identity !== 'unverified') {
        $this->actingAs($actor)->get(route('manage.guests.index'))->assertForbidden();
    }
})->with(['player', 'outsider', 'unverified', 'revoked']);

test('guest assignments and edits reject foreign group ids', function () {
    $foreign = GuestPlayer::factory()->create();
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $foreign->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => app(SaveGuestPlayer::class)->execute($this->organiser, $this->group, ['name' => 'Wrong'], $foreign->id))->toThrow(ModelNotFoundException::class);
    Livewire::actingAs($this->organiser)->test(ManageGuests::class)->call('edit', $foreign->id)->assertNotFound();
    $this->group->update(['is_active' => false]);
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id))->toThrow(AuthorizationException::class);
});

test('guest additions require a future published session', function (string $state) {
    if ($state === 'started') {
        $this->session->forceFill(['starts_at' => now()->subMinute()])->save();
    } else {
        $this->session->forceFill(['status' => $state])->save();
    }
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id))->toThrow(AuthorizationException::class);
})->with(['draft', 'cancelled', 'completed', 'started']);

test('a confirmed guest counts in every capacity display and cannot be added twice', function () {
    $participation = app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id);
    expect($participation->status)->toBe(GuestParticipationStatus::Approved)->and($this->session->confirmedCount())->toBe(1)
        ->and($participation->activities()->sole()->actor_id)->toBe($this->organiser->id);
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id))->toThrow(ValidationException::class);
    $this->actingAs($this->player)->get(route('sessions.index'))->assertSee('1 confirmed');
    $this->get(route('sessions.show', $this->session))->assertSee('1 confirmed')->assertDontSee($this->guest->name);
});

test('guest participation database uniqueness cannot be bypassed', function () {
    app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id);
    SessionParticipantGuest::factory()->create(['volleyball_session_id' => $this->session->id, 'guest_player_id' => $this->guest->id]);
})->throws(QueryException::class);

test('mixed users and guests enforce overflow and the hard maximum in both directions', function () {
    Booking::factory()->approved()->count(11)->create(['volleyball_session_id' => $this->session->id]);
    app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id);
    $other = GuestPlayer::factory()->create(['group_id' => $this->group->id]);
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $other->id))->toThrow(ValidationException::class);
    $extra = app(AddGuestToSession::class)->execute($this->organiser, $this->session, $other->id, true);
    expect($extra->activities()->sole()->overflow_authorized)->toBeTrue();
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    expect(fn () => app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id))->toThrow(ValidationException::class);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id, true);
    $last = GuestPlayer::factory()->create(['group_id' => $this->group->id]);
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $last->id, true, true, 'Still cannot exceed fourteen'))->toThrow(ValidationException::class);
    expect($this->session->confirmedCount())->toBe(14);
});

test('guests cannot bypass an eligible waitlist without an explicit reasoned override', function () {
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $booking->id);
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id))->toThrow(ValidationException::class);
    expect(fn () => app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id, false, true))->toThrow(ValidationException::class);
    $participation = app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id, false, true, 'Player requested to stay waitlisted.');
    expect($participation->activities()->sole()->waitlist_override)->toBeTrue()->and($booking->fresh()->status)->toBe(BookingStatus::Waitlisted);
});

test('capacity edits include approved guests', function () {
    SessionParticipantGuest::factory()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    app(UpdateVolleyballSession::class)->execute($this->organiser, $this->session, ['title' => $this->session->title, 'location_name' => $this->session->location_name,
        'starts_at' => $this->session->starts_at->setTimezone($this->group->timezone)->format('Y-m-d\TH:i'), 'ends_at' => $this->session->ends_at->setTimezone($this->group->timezone)->format('Y-m-d\TH:i'), 'target_capacity' => 12, 'max_capacity' => 12]);
})->throws(ValidationException::class);

test('guest creation and confirmation roll back together if capacity fails', function () {
    Booking::factory()->approved()->count(14)->create(['volleyball_session_id' => $this->session->id]);
    $before = GuestPlayer::count();
    Livewire::actingAs($this->organiser)->test(ManageGuests::class)->call('edit')->set('name', 'Should roll back')->set('sessionId', (string) $this->session->id)->call('save')->assertHasErrors('booking')->assertSee('The session is full');
    expect(GuestPlayer::count())->toBe($before);
});

test('guest UI scopes search escapes names and locks selected identity', function () {
    $this->guest->forceFill(['name' => '<script>guest</script>'])->save();
    $foreign = GuestPlayer::factory()->create(['name' => 'Foreign secret']);
    Livewire::actingAs($this->organiser)->test(ManageGuests::class)->assertSee('&lt;script&gt;guest&lt;/script&gt;', false)->assertDontSee('Foreign secret')
        ->set('search', 'no matching name')->assertSee('No guests to show.');
    Livewire::actingAs($this->organiser)->test(SessionGuests::class, ['session' => $this->session])->set('guestId', (string) $foreign->id)->call('add')->assertNotFound();
    Livewire::actingAs($this->organiser)->test(ManageGuests::class)->set('selectedId', $foreign->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('guest-only creator accounts are retained with friendly feedback', function () {
    $actor = User::factory()->create();
    GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $actor->id, 'role' => GroupRole::Organiser]);
    app(SaveGuestPlayer::class)->execute($actor, $this->group, ['name' => 'History']);
    expect(fn () => app(DeleteAccount::class)->execute($actor))->toThrow(ValidationException::class);
    expect($actor->fresh())->not->toBeNull();
});

test('guest events wait for the outer commit and are discarded on rollback', function () {
    $received = [];
    Event::listen(GuestParticipationChanged::class, function ($event) use (&$received) {
        $received[] = $event;
    });
    DB::beginTransaction();
    app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id);
    expect($received)->toBeEmpty();
    DB::rollBack();
    expect($received)->toBeEmpty()->and($this->session->guestParticipations()->count())->toBe(0);
    DB::beginTransaction();
    app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id);
    expect($received)->toBeEmpty();
    DB::commit();
    expect($received)->toHaveCount(1);
});

test('one guest may be reused across sessions while participation stays unique per session', function () {
    $other = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id]);
    app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id);
    app(AddGuestToSession::class)->execute($this->organiser, $other, $this->guest->id);
    expect($this->guest->participations()->count())->toBe(2)->and($this->session->confirmedCount())->toBe(1)->and($other->confirmedCount())->toBe(1);
});
