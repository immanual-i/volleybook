<?php

use App\Actions\Accounts\DeleteAccount;
use App\Actions\Attendance\MarkAllPresent;
use App\Actions\Attendance\RecordAttendance;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Guests\AddGuestToSession;
use App\Actions\Guests\CancelGuestParticipation;
use App\Actions\Sessions\CancelVolleyballSession;
use App\Enums\AttendanceStatus;
use App\Enums\GroupRole;
use App\Enums\GuestParticipationStatus;
use App\Enums\SessionStatus;
use App\Events\WaitlistVacancyAvailable;
use App\Livewire\Attendance\SessionAttendance;
use App\Livewire\Guests\SessionGuests;
use App\Livewire\Sessions\SessionShow;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\GuestPlayer;
use App\Models\SessionParticipantGuest;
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
    foreach (['admin' => GroupRole::Admin, 'organiser' => GroupRole::Organiser, 'player' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
    $this->session = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id, 'created_by' => $this->admin->id, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $this->booking = Booking::factory()->approved()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $this->player->id]);
    $this->guest = GuestPlayer::factory()->create(['group_id' => $this->group->id]);
    $this->participation = SessionParticipantGuest::factory()->create(['volleyball_session_id' => $this->session->id, 'guest_player_id' => $this->guest->id, 'added_by' => $this->admin->id]);
});

test('attendance records and corrects users and guests without duplicates', function () {
    $user = app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'present');
    $guest = app(RecordAttendance::class)->execute($this->organiser, $this->session, null, $this->guest->id, 'absent');
    expect($user->status)->toBe(AttendanceStatus::Present)->and($guest->status)->toBe(AttendanceStatus::Absent)->and($guest->user_id)->toBeNull();
    $this->travel(1)->minutes();
    $correction = app(RecordAttendance::class)->execute($this->admin, $this->session, null, $this->guest->id, 'present');
    expect($correction->id)->toBe($guest->id)->and(Attendance::count())->toBe(2)->and($correction->marked_by)->toBe($this->admin->id)
        ->and($correction->marked_at->equalTo(now()))->toBeTrue();
});

test('attendance opens at the exact start and remains correctable after completion', function () {
    $this->session->forceFill(['starts_at' => now()->addMinute()])->save();
    expect(fn () => app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'present'))->toThrow(AuthorizationException::class);
    $this->travel(1)->minutes();
    app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'present');
    $this->session->forceFill(['status' => SessionStatus::Completed])->save();
    $this->travel(3)->hours();
    app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'absent');
    expect(Attendance::sole()->status)->toBe(AttendanceStatus::Absent);
});

test('draft and cancelled sessions cannot have attendance', function (string $status) {
    $this->session->forceFill(['status' => $status])->save();
    app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'present');
})->with(['draft', 'cancelled'])->throws(AuthorizationException::class);

test('attendance requires exactly one identity and a valid mark', function (string $case) {
    [$user, $guest, $status] = match ($case) {
        'both' => [$this->player->id, $this->guest->id, 'present'],
        'neither' => [null, null, 'present'],
        default => [$this->player->id, null, 'unknown'],
    };
    app(RecordAttendance::class)->execute($this->organiser, $this->session, $user, $guest, $status);
})->with(['both', 'neither', 'invalid status'])->throws(ValidationException::class);

test('pending waitlisted rejected and cancelled players cannot be marked', function (string $status) {
    $this->booking->forceFill(['status' => $status])->save();
    app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'present');
})->with(['pending', 'waitlisted', 'rejected', 'cancelled'])->throws(ValidationException::class);

test('cancelled or foreign guest identities cannot be marked', function () {
    $this->participation->forceFill(['status' => GuestParticipationStatus::Cancelled])->save();
    expect(fn () => app(RecordAttendance::class)->execute($this->organiser, $this->session, null, $this->guest->id, 'present'))->toThrow(ValidationException::class);
    $foreign = GuestPlayer::factory()->create();
    expect(fn () => app(RecordAttendance::class)->execute($this->organiser, $this->session, null, $foreign->id, 'present'))->toThrow(ValidationException::class);
    $otherUser = User::factory()->create();
    Booking::factory()->approved()->create(['user_id' => $otherUser->id]);
    expect(fn () => app(RecordAttendance::class)->execute($this->organiser, $this->session, $otherUser->id, null, 'present'))->toThrow(ValidationException::class);
});

test('players outsiders unverified and revoked organisers cannot record individual or bulk attendance', function (string $identity) {
    $actor = match ($identity) {
        'outsider' => User::factory()->create(), 'player' => $this->player, default => $this->organiser
    };
    if ($identity === 'unverified') {
        $actor->forceFill(['email_verified_at' => null])->save();
    }
    if ($identity === 'revoked') {
        $this->group->memberships()->where('user_id', $actor->id)->update(['role' => 'player']);
    }
    expect(fn () => app(RecordAttendance::class)->execute($actor, $this->session, $this->player->id, null, 'present'))->toThrow(AuthorizationException::class);
    expect(fn () => app(MarkAllPresent::class)->execute($actor, $this->session))->toThrow(AuthorizationException::class);
    if ($identity !== 'unverified') {
        $this->actingAs($actor)->get(route('manage.sessions.attendance', $this->session))->assertForbidden();
    }
})->with(['player', 'outsider', 'unverified', 'revoked']);

test('other group and inactive group attendance screens are denied', function () {
    $foreign = VolleyballSession::factory()->published()->create();
    $this->actingAs($this->organiser)->get(route('manage.sessions.attendance', $foreign))->assertForbidden();
    $this->group->update(['is_active' => false]);
    expect(fn () => app(MarkAllPresent::class)->execute($this->organiser, $this->session))->toThrow(AuthorizationException::class);
});

test('bulk marking uses the fresh confirmed roster and corrects marks', function () {
    Booking::factory()->create(['volleyball_session_id' => $this->session->id]);
    SessionParticipantGuest::factory()->create(['volleyball_session_id' => $this->session->id, 'status' => 'cancelled']);
    app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'absent');
    app(MarkAllPresent::class)->execute($this->admin, $this->session);
    app(MarkAllPresent::class)->execute($this->admin, $this->session);
    expect(Attendance::count())->toBe(2)->and(Attendance::where('status', 'present')->count())->toBe(2)->and(Attendance::where('marked_by', $this->admin->id)->count())->toBe(2);
    Livewire::actingAs($this->organiser)->test(SessionAttendance::class, ['session' => $this->session])->assertSee('Confirmed participants')->assertSee($this->guest->name)->assertSee('Mark all present');
});

test('bulk attendance is atomic on an outer rollback', function () {
    DB::beginTransaction();
    app(MarkAllPresent::class)->execute($this->organiser, $this->session);
    expect(Attendance::count())->toBe(2);
    DB::rollBack();
    expect(Attendance::count())->toBe(0);
});

test('recorded attendance blocks participant and session cancellation while preserving marks', function () {
    app(MarkAllPresent::class)->execute($this->organiser, $this->session);
    expect(fn () => app(CancelBooking::class)->execute($this->organiser, $this->session, $this->booking->id, 'Must preserve'))->toThrow(ValidationException::class);
    expect(fn () => app(CancelGuestParticipation::class)->execute($this->organiser, $this->session, $this->participation->id, 'Must preserve'))->toThrow(ValidationException::class);
    expect(fn () => app(CancelVolleyballSession::class)->execute($this->organiser, $this->session))->toThrow(ValidationException::class);
    expect($this->session->fresh()->status)->toBe(SessionStatus::Published)->and($this->session->confirmedCount())->toBe(2)->and(Attendance::count())->toBe(2);
    Livewire::actingAs($this->organiser)->test(SessionShow::class, ['session' => $this->session])->call('cancel')->assertHasErrors('session')->assertSee('Attendance has been recorded');
    Livewire::actingAs($this->organiser)->test(SessionGuests::class, ['session' => $this->session])->call('askCancel', $this->participation->id)->set('cancellationReason', 'Protected')->call('cancel')->assertHasErrors('guest')->assertSee('Attendance has been recorded');
});

test('guest cancellation records a reason releases capacity and never promotes the waitlist', function () {
    $this->session->forceFill(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2)])->save();
    $waiting = Booking::factory()->create(['volleyball_session_id' => $this->session->id, 'status' => 'waitlisted', 'waitlisted_at' => now()]);
    $events = [];
    Event::listen(WaitlistVacancyAvailable::class, function ($event) use (&$events) {
        $events[] = $event;
    });
    expect(fn () => app(CancelGuestParticipation::class)->execute($this->organiser, $this->session, $this->participation->id, ''))->toThrow(ValidationException::class);
    app(CancelGuestParticipation::class)->execute($this->organiser, $this->session, $this->participation->id, 'Guest unavailable.');
    expect($this->session->confirmedCount())->toBe(1)->and($events)->toHaveCount(1)->and($waiting->fresh()->status->value)->toBe('waitlisted');
    $same = app(AddGuestToSession::class)->execute($this->organiser, $this->session, $this->guest->id, false, true, 'Waiting player requested to remain waiting.');
    expect($same->id)->toBe($this->participation->id)->and($same->activities()->count())->toBe(2);
});

test('session cancellation cancels and audits guest participation when no attendance exists', function () {
    app(CancelVolleyballSession::class)->execute($this->organiser, $this->session);
    expect($this->participation->fresh()->status)->toBe(GuestParticipationStatus::Cancelled)->and($this->session->confirmedCount())->toBe(0)
        ->and($this->participation->activities()->sole()->reason)->toBe('Session cancelled.');
});

test('foreign participation ids cannot be administratively cancelled', function () {
    $foreign = SessionParticipantGuest::factory()->create();
    Livewire::actingAs($this->organiser)->test(SessionGuests::class, ['session' => $this->session])->call('askCancel', $foreign->id)->assertNotFound();
});

test('attendance UI rejects foreign identities and stale privileges', function () {
    $foreign = User::factory()->create();
    $component = Livewire::actingAs($this->organiser)->test(SessionAttendance::class, ['session' => $this->session]);
    $component->call('mark', 'user', $foreign->id, 'present')->assertHasErrors('attendance')->assertSee('Attendance is only available');
    $component->call('mark', 'user', $this->player->id, 'present')->assertHasNoErrors();
    $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']);
    $component->call('markAllPresent')->assertForbidden();
});

test('attendance session identity is locked', function () {
    Livewire::actingAs($this->organiser)->test(SessionAttendance::class, ['session' => $this->session])->set('session', VolleyballSession::factory()->published()->create());
})->throws(CannotUpdateLockedPropertyException::class);

test('attendance marker accounts are retained', function () {
    app(RecordAttendance::class)->execute($this->organiser, $this->session, $this->player->id, null, 'present');
    expect(fn () => app(DeleteAccount::class)->execute($this->organiser))->toThrow(ValidationException::class);
});

test('database prevents duplicate user and guest attendance', function (string $identity) {
    $data = ['volleyball_session_id' => $this->session->id, 'user_id' => $identity === 'user' ? $this->player->id : null, 'guest_player_id' => $identity === 'guest' ? $this->guest->id : null, 'status' => 'present', 'marked_by' => $this->admin->id, 'marked_at' => now()];
    DB::table('attendances')->insert($data);
    DB::table('attendances')->insert($data);
})->with(['user', 'guest'])->throws(QueryException::class);

test('database rejects participant references from a different session', function (string $identity) {
    $other = VolleyballSession::factory()->published()->create();
    DB::table('attendances')->insert(['volleyball_session_id' => $other->id, 'user_id' => $identity === 'user' ? $this->player->id : null, 'guest_player_id' => $identity === 'guest' ? $this->guest->id : null, 'status' => 'present', 'marked_by' => $this->admin->id, 'marked_at' => now()]);
})->with(['user', 'guest'])->throws(QueryException::class);

test('mysql enforces exactly one attendance identity', function (string $case) {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('MySQL CHECK constraint coverage.');
    }
    DB::table('attendances')->insert(['volleyball_session_id' => $this->session->id, 'user_id' => $case === 'both' ? $this->player->id : null, 'guest_player_id' => $case === 'both' ? $this->guest->id : null, 'status' => 'present', 'marked_by' => $this->admin->id, 'marked_at' => now()]);
})->with(['both', 'neither'])->throws(QueryException::class);
