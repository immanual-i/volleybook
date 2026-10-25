<?php

use App\Actions\Sessions\CancelVolleyballSession;
use App\Actions\Sessions\CreateVolleyballSession;
use App\Actions\Sessions\PublishVolleyballSession;
use App\Actions\Sessions\UpdateVolleyballSession;
use App\Enums\GroupRole;
use App\Enums\SessionStatus;
use App\Livewire\Sessions\SessionEditor;
use App\Livewire\Sessions\SessionIndex;
use App\Livewire\Sessions\SessionShow;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\User;
use App\Models\VolleyballSession;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function volleyballSessionInput(array $overrides = []): array
{
    return array_replace([
        'title' => 'Saturday volleyball',
        'description' => 'Bring indoor shoes and water.',
        'location_name' => 'Community Sports Hall',
        'location_address' => 'Court 2, Main Street',
        'starts_at' => '2026-11-07T18:00',
        'ends_at' => '2026-11-07T20:00',
    ], $overrides);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20T12:00:00Z'));
    $this->group = Group::factory()->defaultGroup()->create();
    foreach (['admin' => GroupRole::Admin, 'organiser' => GroupRole::Organiser, 'player' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
    $this->outsider = User::factory()->create();
    $this->unverified = User::factory()->unverified()->create();
    GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->unverified->id, 'role' => GroupRole::Organiser]);
    $this->draft = VolleyballSession::factory()->create(['group_id' => $this->group->id, 'created_by' => $this->organiser->id]);
});

test('admins and organisers create drafts with default capacities and deadline', function (string $role) {
    $session = app(CreateVolleyballSession::class)->execute($this->{$role}, $this->group, volleyballSessionInput());
    expect($session->status)->toBe(SessionStatus::Draft)->and($session->published_at)->toBeNull()
        ->and($session->target_capacity)->toBe(12)->and($session->max_capacity)->toBe(14)
        ->and($session->group_id)->toBe($this->group->id)->and($session->created_by)->toBe($this->{$role}->id)
        ->and($session->cancellation_deadline_at->toIso8601String())->toBe('2026-11-07T06:00:00+00:00');
})->with(['admin', 'organiser']);

test('players outsiders and unverified accounts cannot create through domain actions', function (string $role) {
    app(CreateVolleyballSession::class)->execute($this->{$role}, $this->group, volleyballSessionInput());
})->with(['player', 'outsider', 'unverified'])->throws(AuthorizationException::class);

test('clients cannot assign group creator or status through session fields', function () {
    $other = Group::factory()->create();
    $input = volleyballSessionInput(['group_id' => $other->id, 'created_by' => $this->outsider->id, 'status' => 'published', 'published_at' => now()]);
    $session = app(CreateVolleyballSession::class)->execute($this->organiser, $this->group, $input);
    app(UpdateVolleyballSession::class)->execute($this->admin, $session, $input);
    expect($session->fresh()->group_id)->toBe($this->group->id)
        ->and($session->fresh()->created_by)->toBe($this->organiser->id)
        ->and($session->fresh()->status)->toBe(SessionStatus::Draft)
        ->and($session->fresh()->published_at)->toBeNull();
});

test('invalid session data is rejected by authoritative actions', function (array $overrides, string $field) {
    try {
        app(CreateVolleyballSession::class)->execute($this->organiser, $this->group, volleyballSessionInput($overrides));
        test()->fail('Expected validation failure.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
    expect(VolleyballSession::count())->toBe(1);
})->with([
    'missing title' => [['title' => '  '], 'title'],
    'missing venue' => [['location_name' => ''], 'location_name'],
    'past start' => [['starts_at' => '2026-10-19T18:00'], 'starts_at'],
    'equal end' => [['ends_at' => '2026-11-07T18:00'], 'ends_at'],
    'earlier end' => [['ends_at' => '2026-11-07T17:00'], 'ends_at'],
    'zero target' => [['target_capacity' => 0], 'target_capacity'],
    'fractional target' => [['target_capacity' => 2.5], 'target_capacity'],
    'target above max' => [['target_capacity' => 13, 'max_capacity' => 12], 'target_capacity'],
    'hard maximum' => [['max_capacity' => 15], 'max_capacity'],
    'negative maximum' => [['max_capacity' => -1], 'max_capacity'],
    'opening after start' => [['booking_opens_at' => '2026-11-07T19:00'], 'booking_opens_at'],
    'closing after start' => [['booking_closes_at' => '2026-11-07T19:00'], 'booking_closes_at'],
    'inverted window' => [['booking_opens_at' => '2026-11-06T12:00', 'booking_closes_at' => '2026-11-06T11:00'], 'booking_closes_at'],
    'late deadline' => [['cancellation_deadline_at' => '2026-11-07T19:00'], 'cancellation_deadline_at'],
    'invalid date' => [['starts_at' => '2026-02-30T18:00'], 'starts_at'],
]);

test('summer wall times are stored as UTC and custom timing rules survive edits', function () {
    $input = volleyballSessionInput([
        'starts_at' => '2027-07-03T18:00', 'ends_at' => '2027-07-03T20:00',
        'booking_opens_at' => '2027-06-26T10:00', 'booking_closes_at' => '2027-07-03T16:00',
        'cancellation_deadline_at' => '2027-07-02T18:00',
    ]);
    $session = app(CreateVolleyballSession::class)->execute($this->organiser, $this->group, $input);
    expect($session->starts_at->format('Y-m-d H:i'))->toBe('2027-07-03 17:00')
        ->and($session->ends_at->format('H:i'))->toBe('19:00')
        ->and($session->booking_opens_at->format('H:i'))->toBe('09:00');
    $this->actingAs($this->organiser);
    Livewire::test(SessionEditor::class, ['session' => $session])->assertSet('starts_at', '2027-07-03T18:00')
        ->set('title', 'Summer games')->call('save')->assertHasNoErrors();
    expect($session->fresh()->cancellation_deadline_at->format('Y-m-d H:i'))->toBe('2027-07-02 17:00');
});

test('skipped or repeated local times are rejected without silently selecting an offset', function (string $start, string $end) {
    app(CreateVolleyballSession::class)->execute($this->organiser, $this->group, volleyballSessionInput(['starts_at' => $start, 'ends_at' => $end]));
})->with([
    'spring skipped hour' => ['2027-03-28T01:30', '2027-03-28T03:30'],
    'autumn repeated hour' => ['2026-10-25T01:30', '2026-10-25T03:30'],
])->throws(ValidationException::class);

test('normal evening sessions keep local time across both daylight saving changes', function (string $start, string $end, string $utc) {
    $session = app(CreateVolleyballSession::class)->execute($this->admin, $this->group, volleyballSessionInput(['starts_at' => $start, 'ends_at' => $end]));
    expect($session->starts_at->format('Y-m-d H:i'))->toBe($utc)
        ->and($session->starts_at->setTimezone('Europe/London')->format('Y-m-d\TH:i'))->toBe($start);
})->with([
    ['2026-10-24T18:00', '2026-10-24T20:00', '2026-10-24 17:00'],
    ['2026-10-25T18:00', '2026-10-25T20:00', '2026-10-25 18:00'],
    ['2027-03-27T18:00', '2027-03-27T20:00', '2027-03-27 18:00'],
    ['2027-03-28T18:00', '2027-03-28T20:00', '2027-03-28 17:00'],
]);

test('the configurable default deadline is stored and can be reset on an edit', function () {
    config(['volleyhub.cancellation_deadline_hours' => 6]);
    $session = app(CreateVolleyballSession::class)->execute($this->admin, $this->group, volleyballSessionInput());
    expect($session->cancellation_deadline_at->format('H:i'))->toBe('12:00');
    $updated = app(UpdateVolleyballSession::class)->execute($this->admin, $session, volleyballSessionInput(['starts_at' => '2026-11-07T19:00', 'cancellation_deadline_at' => '']));
    expect($updated->cancellation_deadline_at->format('H:i'))->toBe('13:00');
});

test('organisers publish explicitly and players can then view session details', function () {
    $this->actingAs($this->player)->get(route('sessions.show', $this->draft))->assertForbidden();
    $this->actingAs($this->organiser);
    Livewire::test(SessionShow::class, ['session' => $this->draft])->call('publish')->assertHasNoErrors()->assertSee('Published');
    expect($this->draft->fresh()->status)->toBe(SessionStatus::Published)->and($this->draft->fresh()->published_at)->not->toBeNull();
    $this->actingAs($this->player)->get(route('sessions.show', $this->draft))->assertOk()->assertSee($this->draft->title);
});

test('cancelling retains published history and cancelled sessions cannot be revived', function () {
    $published = app(PublishVolleyballSession::class)->execute($this->admin, $this->draft);
    $cancelled = app(CancelVolleyballSession::class)->execute($this->organiser, $published);
    expect($cancelled->status)->toBe(SessionStatus::Cancelled)->and($cancelled->published_at)->not->toBeNull();
    $this->actingAs($this->player)->get(route('sessions.show', $cancelled))->assertOk()->assertSee('This session has been cancelled.');
    expect(fn () => app(PublishVolleyballSession::class)->execute($this->admin, $cancelled))->toThrow(AuthorizationException::class);
    expect(fn () => app(UpdateVolleyballSession::class)->execute($this->admin, $cancelled, volleyballSessionInput()))->toThrow(AuthorizationException::class);
});

test('cancelled unpublished drafts remain private', function () {
    $cancelled = app(CancelVolleyballSession::class)->execute($this->admin, $this->draft);
    $this->actingAs($this->player)->get(route('sessions.show', $cancelled))->assertForbidden();
    $this->get(route('sessions.index'))->assertDontSee($this->draft->title);
});

test('players cannot update publish or cancel through direct actions', function (string $action) {
    $handler = app($action);
    if ($handler instanceof UpdateVolleyballSession) {
        $handler->execute($this->player, $this->draft, volleyballSessionInput());
    } else {
        $handler->execute($this->player, $this->draft);
    }
})->with([UpdateVolleyballSession::class, PublishVolleyballSession::class, CancelVolleyballSession::class])->throws(AuthorizationException::class);

test('session management routes deny players and expose no foreign group sessions', function () {
    $this->actingAs($this->player)->get(route('manage.sessions.index'))->assertForbidden();
    $this->get(route('manage.sessions.create'))->assertForbidden();
    $this->get(route('manage.sessions.edit', $this->draft))->assertForbidden();
    $foreign = VolleyballSession::factory()->published()->create(['title' => 'Other group secret']);
    $this->actingAs($this->admin)->get(route('sessions.show', $foreign))->assertForbidden();
    $this->get(route('manage.sessions.edit', $foreign))->assertForbidden();
    $this->get(route('sessions.index'))->assertDontSee('Other group secret');
    $this->get(route('manage.sessions.index'))->assertOk()->assertSee($this->draft->title)->assertDontSee('Other group secret');
});

test('direct actions deny inactive and non-default groups', function () {
    $other = Group::factory()->create();
    expect(fn () => app(CreateVolleyballSession::class)->execute($this->admin, $other, volleyballSessionInput()))->toThrow(AuthorizationException::class);
    $this->group->update(['is_active' => false]);
    expect(fn () => app(PublishVolleyballSession::class)->execute($this->admin, $this->draft))->toThrow(AuthorizationException::class);
});

test('all mutation actions deny sessions from another group', function (string $action) {
    $foreign = VolleyballSession::factory()->create();
    $handler = app($action);
    if ($handler instanceof UpdateVolleyballSession) {
        $handler->execute($this->admin, $foreign, volleyballSessionInput());
    } else {
        $handler->execute($this->admin, $foreign);
    }
})->with([UpdateVolleyballSession::class, PublishVolleyballSession::class, CancelVolleyballSession::class])->throws(AuthorizationException::class);

test('a session cancelled from another screen can no longer be saved by a stale editor', function () {
    $this->actingAs($this->organiser);
    $component = Livewire::test(SessionEditor::class, ['session' => $this->draft]);
    app(CancelVolleyballSession::class)->execute($this->admin, $this->draft);
    $component->call('save')->assertForbidden();
    expect($this->draft->fresh()->status)->toBe(SessionStatus::Cancelled);
});

test('MySQL check constraints reject impossible session data even outside actions', function (array $attributes) {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('MySQL-specific CHECK constraints.');
    }
    $this->draft->forceFill($attributes)->save();
})->with([[['max_capacity' => 15]], [['ends_at' => '2020-01-01 00:00:00']]])->throws(QueryException::class);

test('verification and membership are required for session listings', function () {
    $this->get(route('sessions.index'))->assertRedirect(route('login'));
    $this->actingAs($this->unverified)->get(route('sessions.index'))->assertRedirect(route('verification.notice'));
    $this->actingAs($this->outsider)->get(route('sessions.index'))->assertForbidden();
});

test('livewire session identity is locked against tampering', function () {
    $this->actingAs($this->admin);
    Livewire::test(SessionEditor::class, ['session' => $this->draft])->set('session.id', 99999);
})->throws(CannotUpdateLockedPropertyException::class);

test('livewire management mode cannot be enabled by a player', function () {
    $this->actingAs($this->player);
    Livewire::test(SessionIndex::class)->set('management', true);
})->throws(CannotUpdateLockedPropertyException::class);

test('revoked organiser roles are enforced on an already open editor', function () {
    $this->actingAs($this->organiser);
    $component = Livewire::test(SessionEditor::class, ['session' => $this->draft]);
    $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']);
    $component->call('save')->assertForbidden();
});

test('session forms display field validation and save drafts through domain actions', function () {
    $this->actingAs($this->organiser);
    $component = Livewire::test(SessionEditor::class)->call('save')->assertHasErrors(['title', 'starts_at', 'ends_at', 'location_name'])->assertSee('The title field is required.');
    foreach (volleyballSessionInput() as $key => $value) {
        $component->set($key, $value);
    }
    $component->call('save')->assertHasNoErrors();
    expect(VolleyballSession::where('title', 'Saturday volleyball')->sole()->status)->toBe(SessionStatus::Draft);
});

test('player list includes only published history and filters dates in local timezone', function () {
    $summer = VolleyballSession::factory()->published()->create([
        'group_id' => $this->group->id, 'created_by' => $this->admin->id,
        'title' => 'Just after midnight', 'starts_at' => '2027-07-02 23:30:00', 'ends_at' => '2027-07-03 01:00:00',
    ]);
    $this->actingAs($this->player);
    Livewire::test(SessionIndex::class)->assertSee('Just after midnight')->assertDontSee($this->draft->title)
        ->set('date', '2027-07-03')->assertSee('Just after midnight')
        ->set('date', '2027-07-02')->assertDontSee('Just after midnight')
        ->set('date', 'invalid')->assertSee('Choose a valid calendar date.');
    $this->get(route('sessions.show', $summer))->assertSee('00:30 BST');
});

test('past sessions remain in the past list and cannot be edited or published', function () {
    $past = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id, 'created_by' => $this->admin->id, 'title' => 'Last week', 'starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHours(2)]);
    $this->actingAs($this->player);
    Livewire::test(SessionIndex::class)->assertDontSee('Last week')->set('period', 'past')->assertSee('Last week');
    expect(Gate::forUser($this->admin)->allows('update', $past))->toBeFalse();
    expect(Gate::forUser($this->admin)->allows('publish', $past))->toBeFalse();
});

test('session content is escaped and bookings are never shown as confirmed', function () {
    $session = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id, 'created_by' => $this->admin->id, 'description' => '<script>alert(1)</script>']);
    $this->actingAs($this->player)->get(route('sessions.show', $session))->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', escape: false)->assertDontSee('<script>alert(1)</script>', escape: false)
        ->assertDontSee('Booking Confirmed')->assertDontSee('Request to Join');
});

test('creator account deletion is blocked to preserve sessions', function () {
    $this->actingAs($this->organiser);
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')
        ->assertHasErrors('account')->assertSee('Your account has created sessions');
    expect($this->organiser->fresh())->not->toBeNull()->and($this->draft->fresh())->not->toBeNull();
});

test('database foreign keys retain session creators even outside the application', function () {
    $this->organiser->delete();
})->throws(QueryException::class);
