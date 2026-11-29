<?php

use App\Actions\Attendance\RecordAttendance;
use App\Actions\Bookings\ApproveBooking;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\RequestSessionBooking;
use App\Actions\Guests\AddGuestToSession;
use App\Actions\Guests\CancelGuestParticipation;
use App\Actions\Series\GenerateRecurringSessions;
use App\Actions\Series\SaveSessionSeries;
use App\Actions\Sessions\UpdateVolleyballSession;
use App\Models\SessionSeries;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || ! str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
    throw new RuntimeException('Concurrency workers only run against a dedicated MySQL test database.');
}

$operation = $argv[1];
$data = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
$barrier = $argv[3];
$tag = $argv[4];
$actor = User::findOrFail($data['actor']);
$session = VolleyballSession::findOrFail($data['session']);
touch($barrier.'/ready-'.$tag);
$deadline = microtime(true) + 15;
while (! file_exists($barrier.'/go')) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Concurrency barrier timed out.');
    }
    usleep(10000);
}

try {
    match ($operation) {
        'approve' => app(ApproveBooking::class)->execute($actor, $session, $data['booking'], $data['overflow'] ?? false),
        'cancel' => app(CancelBooking::class)->execute($actor, $session, $data['booking'], $data['reason'] ?? null),
        'guest' => app(AddGuestToSession::class)->execute($actor, $session, $data['guest'], $data['overflow'] ?? false),
        'cancel-guest' => app(CancelGuestParticipation::class)->execute($actor, $session, $data['participation'], 'Concurrency check cancellation.'),
        'attendance' => app(RecordAttendance::class)->execute($actor, $session, $data['user'] ?? null, $data['guest'] ?? null, 'present'),
        'generate-series' => app(GenerateRecurringSessions::class)->execute($actor, SessionSeries::findOrFail($data['series'])),
        'pause-series' => app(SaveSessionSeries::class)->execute($actor, $session->group, ['title' => 'Paused race series', 'location_name' => 'Hall', 'weekday' => 6, 'local_start_time' => '18:00', 'starts_on' => now()->toDateString(), 'is_active' => false], $data['series']),
        'request' => app(RequestSessionBooking::class)->execute($actor, $session),
        'resize' => app(UpdateVolleyballSession::class)->execute($actor, $session, [
            'title' => $session->title, 'location_name' => $session->location_name,
            'starts_at' => $session->starts_at->setTimezone($session->group->timezone)->format('Y-m-d\TH:i'),
            'ends_at' => $session->ends_at->setTimezone($session->group->timezone)->format('Y-m-d\TH:i'),
            'target_capacity' => $session->target_capacity, 'max_capacity' => $data['maximum'],
        ]),
        default => throw new RuntimeException('Unknown concurrency operation.'),
    };
    echo json_encode(['ok' => true], JSON_THROW_ON_ERROR);
} catch (ValidationException|AuthorizationException $exception) {
    echo json_encode(['ok' => false, 'error' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR);
}
