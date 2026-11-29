<?php

use App\Actions\Bookings\ApproveBooking;
use App\Actions\Bookings\RequestSessionBooking;
use App\Enums\BookingStatus;
use App\Enums\GroupRole;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\BookingActivity;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\GuestParticipationActivity;
use App\Models\GuestPlayer;
use App\Models\SessionParticipantGuest;
use App\Models\SessionSeries;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/** Launch independent Laravel processes at one barrier, using committed fixture rows. */
function raceBookingOperations(array $operations): array
{
    $directory = storage_path('framework/testing/booking-race-'.Str::uuid());
    File::makeDirectory($directory, 0755, true);
    $connection = config('database.connections.mysql');
    $environment = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $connection['host'],
        'DB_PORT' => (string) $connection['port'], 'DB_DATABASE' => $connection['database'], 'DB_USERNAME' => $connection['username'],
        'DB_PASSWORD' => $connection['password'], 'DB_SOCKET' => $connection['unix_socket'], 'DB_URL' => '',
        'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'PAO_DISABLE' => '1',
    ];
    $processes = [];

    try {
        foreach ($operations as $index => [$operation, $data]) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/booking-worker.php'), $operation, json_encode($data, JSON_THROW_ON_ERROR), $directory, (string) $index], base_path(), $environment, timeout: 25);
            $process->start();
            $processes[] = $process;
        }
        $deadline = microtime(true) + 15;
        while (count(File::glob($directory.'/ready-*')) !== count($operations)) {
            foreach ($processes as $process) {
                if (! $process->isRunning()) {
                    throw new RuntimeException('Worker failed before barrier: '.$process->getErrorOutput().$process->getOutput());
                }
            }
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Workers did not reach the barrier.');
            }
            usleep(10000);
        }
        touch($directory.'/go');
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            if (! $process->isSuccessful()) {
                throw new RuntimeException($process->getErrorOutput().$process->getOutput());
            }
            $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }

        return $results;
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
        File::deleteDirectory($directory);
    }
}

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql' || ! str_starts_with(DB::selectOne('SELECT VERSION() AS version')->version, '8.')) {
        $this->markTestSkipped('Separate-process capacity tests require MySQL 8.');
    }
    $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
    $this->group = Group::factory()->defaultGroup()->create();
    foreach (['organiser' => GroupRole::Organiser, 'first' => GroupRole::Player, 'second' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
    $this->session = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id, 'created_by' => $this->organiser->id]);
});

afterEach(function () {
    if (DB::getDriverName() === 'mysql' && str_starts_with(DB::selectOne('SELECT VERSION() AS version')->version, '8.')) {
        $this->artisan('migrate:fresh', ['--force' => true]);
    }
});

test('simultaneous overflow approvals cannot fill the final hard-capacity spot twice', function () {
    Booking::factory()->approved()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    $first = app(RequestSessionBooking::class)->execute($this->first, $this->session);
    $second = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    $results = raceBookingOperations([
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $first->id, 'overflow' => true]],
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $second->id, 'overflow' => true]],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)
        ->and($this->session->confirmedCount())->toBe(14)
        ->and(BookingActivity::where('to_status', 'approved')->count())->toBe(1);
});

test('simultaneous normal approvals cannot silently cross the target', function () {
    Booking::factory()->approved()->count(11)->create(['volleyball_session_id' => $this->session->id]);
    $first = app(RequestSessionBooking::class)->execute($this->first, $this->session);
    $second = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    $results = raceBookingOperations([
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $first->id]],
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $second->id]],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)->and($this->session->confirmedCount())->toBe(12);
});

test('capacity reduction and approval serialize against the same session lock', function () {
    Booking::factory()->approved()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    $booking = app(RequestSessionBooking::class)->execute($this->first, $this->session);
    $results = raceBookingOperations([
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $booking->id, 'overflow' => true]],
        ['resize', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'maximum' => 13]],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)
        ->and($this->session->confirmedCount())->toBeLessThanOrEqual($this->session->fresh()->max_capacity);
});

test('cancellation and approval cannot overbook or invent an automatic promotion', function () {
    Booking::factory()->approved()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    $first = app(RequestSessionBooking::class)->execute($this->first, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $first->id, true);
    $second = app(RequestSessionBooking::class)->execute($this->second, $this->session);
    $results = raceBookingOperations([
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $second->id, 'overflow' => true]],
        ['cancel', ['actor' => $this->first->id, 'session' => $this->session->id, 'booking' => $first->id]],
    ]);
    expect($first->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($this->session->confirmedCount())->toBeIn([13, 14])
        ->and($second->fresh()->status === BookingStatus::Approved)->toBe($results[0]['ok']);
});

test('simultaneous requests by the same player create one active row and one transition', function () {
    $data = ['actor' => $this->first->id, 'session' => $this->session->id];
    $results = raceBookingOperations([['request', $data], ['request', $data]]);
    expect(array_column($results, 'ok'))->toContain(true, false)
        ->and(Booking::count())->toBe(1)->and(BookingActivity::count())->toBe(1);
});

test('a guest and a booking approval cannot take the same final place', function () {
    Booking::factory()->approved()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    $booking = app(RequestSessionBooking::class)->execute($this->first, $this->session);
    $guest = GuestPlayer::factory()->create(['group_id' => $this->group->id]);
    $results = raceBookingOperations([
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $booking->id, 'overflow' => true]],
        ['guest', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'guest' => $guest->id, 'overflow' => true]],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)->and($this->session->confirmedCount())->toBe(14);
});

test('simultaneous guest approvals respect both target and maximum', function (int $count, bool $overflow) {
    Booking::factory()->approved()->count($count)->create(['volleyball_session_id' => $this->session->id]);
    $guests = GuestPlayer::factory()->count(2)->create(['group_id' => $this->group->id]);
    $results = raceBookingOperations([
        ['guest', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'guest' => $guests[0]->id, 'overflow' => $overflow]],
        ['guest', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'guest' => $guests[1]->id, 'overflow' => $overflow]],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)->and($this->session->confirmedCount())->toBe($count + 1)
        ->and(GuestParticipationActivity::where('to_status', 'approved')->count())->toBe(1);
})->with([[11, false], [13, true]]);

test('guest approval and a capacity reduction share the same lock', function () {
    Booking::factory()->approved()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    $guest = GuestPlayer::factory()->create(['group_id' => $this->group->id]);
    $results = raceBookingOperations([
        ['guest', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'guest' => $guest->id, 'overflow' => true]],
        ['resize', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'maximum' => 13]],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)
        ->and($this->session->confirmedCount())->toBeLessThanOrEqual($this->session->fresh()->max_capacity);
});

test('guest cancellation and booking approval cannot exceed the combined maximum', function () {
    Booking::factory()->approved()->count(13)->create(['volleyball_session_id' => $this->session->id]);
    $guest = SessionParticipantGuest::factory()->create(['volleyball_session_id' => $this->session->id]);
    $booking = app(RequestSessionBooking::class)->execute($this->first, $this->session);
    $results = raceBookingOperations([
        ['approve', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $booking->id, 'overflow' => true]],
        ['cancel-guest', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'participation' => $guest->id]],
    ]);
    expect($guest->fresh()->status->value)->toBe('cancelled')->and($this->session->confirmedCount())->toBeIn([13, 14])
        ->and($booking->fresh()->status === BookingStatus::Approved)->toBe($results[0]['ok']);
});

test('simultaneous additions of the same guest retain one participation and transition', function () {
    $guest = GuestPlayer::factory()->create(['group_id' => $this->group->id]);
    $data = ['actor' => $this->organiser->id, 'session' => $this->session->id, 'guest' => $guest->id];
    $results = raceBookingOperations([['guest', $data], ['guest', $data]]);
    expect(array_column($results, 'ok'))->toContain(true, false)->and(SessionParticipantGuest::count())->toBe(1)->and(GuestParticipationActivity::count())->toBe(1);
});

test('attendance recording racing cancellation cannot leave attendance for a cancelled player', function () {
    $this->session->forceFill(['starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()])->save();
    $booking = Booking::factory()->approved()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $this->first->id]);
    $results = raceBookingOperations([
        ['attendance', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'user' => $this->first->id]],
        ['cancel', ['actor' => $this->organiser->id, 'session' => $this->session->id, 'booking' => $booking->id, 'reason' => 'Concurrency check cancellation.']],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)
        ->and(Attendance::exists())->toBe($booking->fresh()->status === BookingStatus::Approved);
});

test('independent recurring generators create one immutable slot per local week', function () {
    $series = SessionSeries::factory()->create(['group_id' => $this->group->id, 'created_by' => $this->organiser->id, 'generation_owner_id' => $this->organiser->id]);
    $data = ['actor' => $this->organiser->id, 'session' => $this->session->id, 'series' => $series->id];
    $results = raceBookingOperations([['generate-series', $data], ['generate-series', $data]]);
    expect(array_column($results, 'ok'))->toBe([true, true])->and($series->sessions()->count())->toBe(8)
        ->and($series->sessions()->distinct()->count('occurrence_week'))->toBe(8)
        ->and($series->sessions()->whereNotNull('published_at')->exists())->toBeFalse();
});

test('pausing and generating a weekly series serialize without publishing or erasing occurrences', function () {
    $series = SessionSeries::factory()->create(['group_id' => $this->group->id, 'created_by' => $this->organiser->id, 'generation_owner_id' => $this->organiser->id]);
    $data = ['actor' => $this->organiser->id, 'session' => $this->session->id, 'series' => $series->id];
    $results = raceBookingOperations([['generate-series', $data], ['pause-series', $data]]);
    expect($results[1]['ok'])->toBeTrue()->and($series->fresh()->is_active)->toBeFalse()
        ->and($series->sessions()->count())->toBeIn([0, 8])->and($series->sessions()->where('status', '!=', 'draft')->exists())->toBeFalse();
});
