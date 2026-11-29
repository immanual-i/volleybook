<?php

use App\Actions\Accounts\DeleteAccount;
use App\Actions\Bookings\ApproveBooking;
use App\Actions\Bookings\RequestSessionBooking;
use App\Actions\Series\GenerateRecurringSessions;
use App\Actions\Series\SaveSessionSeries;
use App\Actions\Sessions\CancelVolleyballSession;
use App\Actions\Sessions\PublishVolleyballSession;
use App\Actions\Sessions\UpdateVolleyballSession;
use App\Enums\BookingStatus;
use App\Enums\GroupRole;
use App\Enums\SessionStatus;
use App\Livewire\Series\SeriesEditor;
use App\Livewire\Series\SeriesIndex;
use App\Livewire\Sessions\SessionIndex;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\SessionSeries;
use App\Models\User;
use App\Models\VolleyballSession;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function weeklySeriesInput(array $overrides = []): array
{
    return array_replace(['title' => 'Weekly Saturday game', 'location_name' => 'Community Hall', 'weekday' => 6, 'local_start_time' => '18:00',
        'duration_minutes' => 120, 'starts_on' => '2026-10-20', 'ends_on' => null, 'target_capacity' => 12, 'max_capacity' => 14, 'is_active' => true], $overrides);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20T12:00:00Z'));
    $this->group = Group::factory()->defaultGroup()->create();
    foreach (['admin' => GroupRole::Admin, 'organiser' => GroupRole::Organiser, 'player' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
});

test('weekly generation is idempotent private and holds local time through autumn DST', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['group_id' => 999, 'created_by' => 999, 'generation_owner_id' => 999, 'timezone' => 'Pacific/Auckland']));
    expect($series->group_id)->toBe($this->group->id)->and($series->created_by)->toBe($this->organiser->id)->and($series->generation_owner_id)->toBe($this->organiser->id)->and($series->timezone)->toBe('Europe/London');
    $report = app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    $sessions = $series->sessions()->orderBy('starts_at')->get();
    expect($report['created'])->toBe(8)->and($sessions)->toHaveCount(8)->and($sessions->pluck('status')->unique()->all())->toBe([SessionStatus::Draft])
        ->and($sessions->whereNotNull('published_at'))->toHaveCount(0)->and($sessions->map(fn ($session) => $session->starts_at->setTimezone('Europe/London')->format('H:i'))->unique()->all())->toBe(['18:00'])
        ->and($sessions[0]->starts_at->format('H:i'))->toBe('17:00')->and($sessions[1]->starts_at->format('H:i'))->toBe('18:00')
        ->and($sessions[0]->cancellation_deadline_at->equalTo($sessions[0]->starts_at->subHours(12)))->toBeTrue();
    $again = app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    expect($again['created'])->toBe(0)->and($again['existing'])->toBe(8)->and($series->sessions()->count())->toBe(8);
    $this->actingAs($this->player)->get(route('sessions.index'))->assertDontSee('Weekly Saturday game');
});

test('spring recurrence retains the local start across clock changes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-01T12:00:00Z'));
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['weekday' => 7, 'starts_on' => '2026-03-01']));
    app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    $before = $series->sessions()->whereDate('occurrence_week', '2026-03-16')->sole();
    $after = $series->sessions()->whereDate('occurrence_week', '2026-03-23')->sole();
    expect($before->starts_at->format('H:i'))->toBe('18:00')->and($after->starts_at->format('H:i'))->toBe('17:00')
        ->and($after->starts_at->setTimezone('Europe/London')->format('H:i'))->toBe('18:00');
});

test('nonexistent and ambiguous starts are skipped with persisted reports', function (string $now, string $start, string $end, string $skipped, string $reason, int $count) {
    $this->travelTo(CarbonImmutable::parse($now));
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['weekday' => 7, 'local_start_time' => '01:30', 'starts_on' => $start, 'ends_on' => $end]));
    $report = app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    expect($report['created'])->toBe($count)->and($report['skipped'])->toHaveCount(1)->and($report['skipped'][0]['date'])->toBe($skipped)
        ->and($report['skipped'][0]['reason'])->toContain($reason)->and($series->fresh()->generation_report['skipped'])->toBe($report['skipped']);
})->with([
    ['2026-03-20T12:00:00Z', '2026-03-20', '2026-04-05', '2026-03-29', 'does not exist', 2],
    ['2026-10-20T12:00:00Z', '2026-10-20', '2026-11-01', '2026-10-25', 'occurs twice', 1],
]);

test('duration remains elapsed minutes over a clock change', function (string $now, string $date, string $endTime) {
    $this->travelTo(CarbonImmutable::parse($now));
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['weekday' => 7, 'local_start_time' => '00:30', 'duration_minutes' => 180, 'starts_on' => $date, 'ends_on' => $date]));
    app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    $session = $series->sessions()->sole();
    expect((int) $session->starts_at->diffInMinutes($session->ends_at))->toBe(180)->and($session->ends_at->setTimezone('Europe/London')->format('H:i'))->toBe($endTime);
})->with([['2026-03-28T12:00:00Z', '2026-03-29', '04:30'], ['2026-10-24T12:00:00Z', '2026-10-25', '02:30']]);

test('series dates and rolling horizon bound generation without backfilling past sessions', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['starts_on' => '2026-11-07', 'ends_on' => '2026-11-14']));
    expect(app(GenerateRecurringSessions::class)->execute($this->organiser, $series)['created'])->toBe(2);
    $other = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['starts_on' => '2026-01-01']));
    config(['volleyhub.recurrence_weeks' => 1]);
    expect(app(GenerateRecurringSessions::class)->execute($this->organiser, $other)['created'])->toBe(1)
        ->and($other->sessions()->where('starts_at', '<=', now())->exists())->toBeFalse();
});

test('rule edits preserve existing weeks bookings and capacities even when weekday changes', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    $first = $series->sessions()->oldest('starts_at')->firstOrFail();
    app(PublishVolleyballSession::class)->execute($this->organiser, $first);
    $booking = app(RequestSessionBooking::class)->execute($this->player, $first);
    app(ApproveBooking::class)->execute($this->organiser, $first, $booking->id);
    app(SaveSessionSeries::class)->execute($this->admin, $this->group, weeklySeriesInput(['title' => 'New rule', 'weekday' => 5, 'local_start_time' => '19:00', 'max_capacity' => 12]), $series->id);
    $report = app(GenerateRecurringSessions::class)->execute($this->admin, $series);
    expect($report['created'])->toBe(0)->and($series->sessions()->count())->toBe(8)->and($first->fresh()->title)->toBe('Weekly Saturday game')
        ->and($first->fresh()->max_capacity)->toBe(14)->and($booking->fresh()->status)->toBe(BookingStatus::Approved)->and($series->fresh()->created_by)->toBe($this->organiser->id)
        ->and($series->fresh()->generation_owner_id)->toBe($this->admin->id);
    $this->travel(1)->weeks();
    expect(app(GenerateRecurringSessions::class)->execute($this->admin, $series)['created'])->toBe(1);
    expect($series->sessions()->where('title', 'New rule')->sole()->starts_at->setTimezone('Europe/London')->format('N H:i'))->toBe('5 19:00');
});

test('individual edits and cancellations never recreate the original week', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    $sessions = $series->sessions()->orderBy('starts_at')->get();
    $originalWeek = $sessions[0]->occurrence_week->format('Y-m-d');
    app(UpdateVolleyballSession::class)->execute($this->organiser, $sessions[0], ['title' => 'Moved occurrence', 'location_name' => 'Another hall',
        'starts_at' => '2026-11-02T18:00', 'ends_at' => '2026-11-02T20:00', 'session_series_id' => null, 'occurrence_week' => '2026-11-02']);
    app(CancelVolleyballSession::class)->execute($this->organiser, $sessions[1]);
    expect(app(GenerateRecurringSessions::class)->execute($this->organiser, $series)['created'])->toBe(0)
        ->and($sessions[0]->fresh()->occurrence_week->format('Y-m-d'))->toBe($originalWeek)
        ->and($sessions[1]->fresh()->status)->toBe(SessionStatus::Cancelled)->and($series->sessions()->count())->toBe(8)
        ->and($sessions[2]->fresh()->title)->toBe('Weekly Saturday game');
});

test('paused series retains sessions and cannot generate until resumed', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['is_active' => false]), $series->id);
    expect(fn () => app(GenerateRecurringSessions::class)->execute($this->organiser, $series))->toThrow(AuthorizationException::class);
    $this->artisan('volleyhub:generate-sessions')->assertSuccessful();
    expect($series->sessions()->count())->toBe(8);
});

test('scheduler rechecks owner permissions and saving restores ownership without promotion', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']);
    $this->artisan('volleyhub:generate-sessions')->expectsOutputToContain('no longer has verified organiser access')->assertSuccessful();
    expect($series->sessions()->count())->toBe(0);
    app(SaveSessionSeries::class)->execute($this->admin, $this->group, weeklySeriesInput(), $series->id);
    $this->artisan('volleyhub:generate-sessions')->assertSuccessful();
    expect($series->sessions()->count())->toBe(8)->and($this->group->roleFor($this->organiser))->toBe(GroupRole::Player);
});

test('weekly series mutations deny players outsiders unverified and foreign group resources', function (string $case) {
    $actor = $case === 'outsider' ? User::factory()->create() : ($case === 'player' ? $this->player : $this->organiser);
    if ($case === 'unverified') {
        $actor->forceFill(['email_verified_at' => null])->save();
    }
    $group = $this->group;
    if ($case === 'foreign') {
        $group = Group::factory()->create();
        $group->users()->attach($actor, ['role' => 'admin', 'joined_at' => now()]);
    }
    app(SaveSessionSeries::class)->execute($actor, $group, weeklySeriesInput());
})->with(['player', 'outsider', 'unverified', 'foreign'])->throws(AuthorizationException::class);

test('weekly inputs are validated on the server', function (array $invalid) {
    app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput($invalid));
})->with([[['weekday' => 0]], [['local_start_time' => '25:00']], [['duration_minutes' => 0]], [['duration_minutes' => 1441]], [['starts_on' => 'invalid']], [['ends_on' => '2026-01-01']], [['max_capacity' => 15]], [['target_capacity' => 13, 'max_capacity' => 12]], [['is_active' => 'yes']], [['title' => '']]])->throws(ValidationException::class);

test('series UI creates drafts shows reports filters occurrences and locks identity', function () {
    Livewire::actingAs($this->organiser)->test(SeriesEditor::class)->set('title', 'UI weekly game')->set('location_name', 'Hall')->set('ends_on', '2026-11-01')->call('save')->assertHasNoErrors()->assertRedirect(route('manage.series.index'));
    $series = $this->group->sessionSeries()->sole();
    Livewire::actingAs($this->organiser)->test(SeriesIndex::class)->assertSee('UI weekly game')->assertSee('2 retained occurrences')->call('generate', $series->id)->assertSee('0 new, 2 existing');
    Livewire::actingAs($this->organiser)->withQueryParams(['series' => (string) $series->id])->test(SessionIndex::class, ['management' => true])->assertSee('UI weekly game');
    $foreign = SessionSeries::factory()->create();
    Livewire::actingAs($this->organiser)->test(SeriesIndex::class)->call('generate', $foreign->id)->assertNotFound();
    Livewire::actingAs($this->organiser)->test(SeriesEditor::class, ['series' => $series])->set('series', $foreign);
})->throws(CannotUpdateLockedPropertyException::class);

test('stale series editor and inactive group cannot retain permissions', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    $component = Livewire::actingAs($this->organiser)->test(SeriesEditor::class, ['series' => $series]);
    $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']);
    $component->call('save')->assertForbidden();
    $this->group->update(['is_active' => false]);
    expect(fn () => app(GenerateRecurringSessions::class)->execute($this->admin, $series))->toThrow(AuthorizationException::class);
});

test('series creator and automation owner history prevents account deletion', function () {
    app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['is_active' => false]));
    expect(fn () => app(DeleteAccount::class)->execute($this->organiser))->toThrow(ValidationException::class, 'weekly series history');
});

test('database prevents duplicate origin weeks and cross group series references', function (string $case) {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    $first = $series->sessions()->firstOrFail();
    VolleyballSession::factory()->create(['group_id' => $case === 'duplicate' ? $this->group->id : Group::factory()->create()->id, 'session_series_id' => $series->id, 'occurrence_week' => $case === 'duplicate' ? $first->occurrence_week : '2027-01-04']);
})->with(['duplicate', 'foreign'])->throws(QueryException::class);

test('mysql checks enforce weekly rule bounds and paired occurrence metadata', function (string $case) {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('MySQL CHECK constraint coverage.');
    }
    if ($case === 'rule') {
        SessionSeries::factory()->create(['weekday' => 0]);
    } else {
        $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
        VolleyballSession::factory()->create(['group_id' => $this->group->id, 'session_series_id' => $series->id]);
    }
})->with(['rule', 'metadata'])->throws(QueryException::class);

test('hourly scheduler is registered with overlap and single-server protection', function () {
    $events = collect(Schedule::events())->filter(fn ($event) => str_contains($event->command ?? '', 'volleyhub:generate-sessions'));
    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('0 * * * *')->and($events->first()->withoutOverlapping)->toBeTrue()->and($events->first()->onOneServer)->toBeTrue();
});

test('generation rolls back occurrences and report together and clamps the configured horizon', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    try {
        DB::transaction(function () use ($series) {
            app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
            throw new RuntimeException('Intentional generation rollback');
        });
    } catch (RuntimeException) {
    }
    expect($series->sessions()->count())->toBe(0)->and($series->fresh()->last_generated_at)->toBeNull();
    config(['volleyhub.recurrence_weeks' => 999]);
    expect(app(GenerateRecurringSessions::class)->execute($this->organiser, $series)['created'])->toBe(12);
});

test('series pages deny player reads and cross-group editing', function () {
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput());
    $this->actingAs($this->player)->get(route('manage.series.index'))->assertForbidden();
    $this->get(route('manage.series.edit', $series))->assertForbidden();
    $foreign = SessionSeries::factory()->create();
    $this->actingAs($this->organiser)->get(route('manage.series.edit', $foreign))->assertForbidden();
});

test('editing a generated occurrence preserves an unchanged repeated-hour end instant', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-24T12:00:00Z'));
    $series = app(SaveSessionSeries::class)->execute($this->organiser, $this->group, weeklySeriesInput(['weekday' => 7, 'local_start_time' => '00:30', 'duration_minutes' => 120, 'starts_on' => '2026-10-25', 'ends_on' => '2026-10-25']));
    app(GenerateRecurringSessions::class)->execute($this->organiser, $series);
    $session = $series->sessions()->sole();
    $originalEnd = $session->ends_at->toIso8601String();
    $input = ['title' => $session->title, 'location_name' => 'Corrected venue', 'starts_at' => '2026-10-25T00:30', 'ends_at' => '2026-10-25T01:30'];
    app(UpdateVolleyballSession::class)->execute($this->organiser, $session, $input);
    expect($session->fresh()->ends_at->toIso8601String())->toBe($originalEnd)->and($session->fresh()->location_name)->toBe('Corrected venue');
    expect(fn () => app(UpdateVolleyballSession::class)->execute($this->organiser, $session, array_replace($input, ['ends_at' => '2026-10-25T01:45'])))->toThrow(ValidationException::class);
});
