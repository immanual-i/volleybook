<?php

use App\Actions\Accounts\DeleteAccount;
use App\Actions\Bookings\ApproveBooking;
use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\MoveBookingToWaitlist;
use App\Actions\Bookings\RejectBooking;
use App\Actions\Bookings\RequestSessionBooking;
use App\Actions\Sessions\CancelVolleyballSession;
use App\Enums\GroupRole;
use App\Enums\SessionNoticeType;
use App\Livewire\Notifications\NotificationInbox;
use App\Models\Booking;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\SessionParticipantGuest;
use App\Models\User;
use App\Models\VolleyballSession;
use App\Notifications\SessionNotice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

function processDomainNotificationQueue(): void
{
    $count = 0;
    while ($job = Queue::connection('database')->pop()) {
        try {
            $job->fire();
            $job->delete();
        } catch (Throwable $exception) {
            $job->delete();
            throw $exception;
        }
        if (++$count > 50) {
            throw new RuntimeException('Unexpected notification queue loop.');
        }
    }
}

function inboxFixture(User $recipient, Group $group, VolleyballSession $session, string $title): string
{
    $id = (string) Str::uuid();
    $recipient->notifications()->create(['id' => $id, 'type' => SessionNotice::class, 'data' => ['group_id' => $group->id, 'session_id' => $session->id,
        'heading' => 'Booking update', 'title' => $title, 'date' => '7 November 2026, 18:00 GMT', 'status' => 'Pending', 'url' => 'https://untrusted.example/ignored']]);

    return $id;
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20T12:00:00Z'));
    $this->group = Group::factory()->defaultGroup()->create();
    foreach (['admin' => GroupRole::Admin, 'organiser' => GroupRole::Organiser, 'player' => GroupRole::Player, 'other' => GroupRole::Player] as $name => $role) {
        $this->{$name} = User::factory()->create();
        GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->{$name}->id, 'role' => $role]);
    }
    $this->session = VolleyballSession::factory()->published()->create(['group_id' => $this->group->id, 'created_by' => $this->admin->id]);
});

test('new requests notify only current verified organisers with queued after-commit notices', function () {
    Notification::fake();
    app(RequestSessionBooking::class)->execute($this->player, $this->session);
    Notification::assertSentTo([$this->admin, $this->organiser], SessionNotice::class, fn ($notice) => $notice->kind === SessionNoticeType::Requested && $notice->afterCommit === true && $notice instanceof ShouldQueue);
    Notification::assertNotSentTo([$this->player, $this->other], SessionNotice::class);
    Notification::assertCount(2);
});

test('booking decisions notify only the affected player', function (string $decision, SessionNoticeType $kind) {
    Notification::fake();
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    Notification::fake();
    match ($decision) {
        'approve' => app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id),
        'reject' => app(RejectBooking::class)->execute($this->organiser, $this->session, $booking->id, 'No available court.'),
        'waitlist' => app(MoveBookingToWaitlist::class)->execute($this->organiser, $this->session, $booking->id),
        'cancel' => app(CancelBooking::class)->execute($this->player, $this->session, $booking->id),
    };
    Notification::assertSentTo($this->player, SessionNotice::class, fn ($notice) => $notice->kind === $kind);
    Notification::assertNotSentTo([$this->admin, $this->organiser, $this->other], SessionNotice::class);
    Notification::assertCount(1);
})->with([['approve', SessionNoticeType::Approved], ['reject', SessionNoticeType::Rejected], ['waitlist', SessionNoticeType::Waitlisted], ['cancel', SessionNoticeType::Cancelled]]);

test('session cancellation deduplicates recipients and replaces individual cancellation notices', function () {
    foreach ([[$this->player, 'pending'], [$this->other, 'waitlisted'], [$this->organiser, 'approved']] as [$user, $status]) {
        Booking::factory()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $user->id, 'status' => $status]);
    }
    SessionParticipantGuest::factory()->create(['volleyball_session_id' => $this->session->id]);
    $cancelled = User::factory()->create();
    GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $cancelled->id, 'role' => 'player']);
    Booking::factory()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $cancelled->id, 'status' => 'cancelled']);
    Notification::fake();
    app(CancelVolleyballSession::class)->execute($this->admin, $this->session);
    Notification::assertSentTo([$this->admin, $this->organiser, $this->player, $this->other], SessionNotice::class, fn ($notice) => $notice->kind === SessionNoticeType::SessionCancelled);
    Notification::assertNotSentTo($cancelled, SessionNotice::class);
    Notification::assertCount(4);
});

test('cancelled drafts generate no cancellation emails or inbox notices', function () {
    $this->session->forceFill(['status' => 'draft', 'published_at' => null])->save();
    Notification::fake();
    app(CancelVolleyballSession::class)->execute($this->admin, $this->session);
    Notification::assertNothingSent();
});

test('an approved cancellation notifies organisers of a genuine vacancy without notifying the waitlist player', function () {
    $booking = Booking::factory()->approved()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $this->player->id]);
    Booking::factory()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $this->other->id, 'status' => 'waitlisted', 'waitlisted_at' => now()]);
    Notification::fake();
    app(CancelBooking::class)->execute($this->player, $this->session, $booking->id);
    Notification::assertSentTo([$this->admin, $this->organiser], SessionNotice::class, fn ($notice) => $notice->kind === SessionNoticeType::Vacancy);
    Notification::assertNotSentTo($this->other, SessionNotice::class);
    Notification::assertCount(3);
});

test('vacancy notices are suppressed when no longer actionable', function (string $case) {
    Booking::factory()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $this->other->id, 'status' => 'waitlisted']);
    $notice = new SessionNotice(SessionNoticeType::Vacancy, $this->session->id);
    expect($notice->shouldSend($this->organiser, 'mail'))->toBeTrue();
    match ($case) {
        'full' => Booking::factory()->approved()->count(14)->create(['volleyball_session_id' => $this->session->id]),
        'cancelled' => $this->session->forceFill(['status' => 'cancelled'])->save(),
        'started' => $this->session->forceFill(['starts_at' => now()->subMinute()])->save(),
        'ineligible' => $this->group->memberships()->where('user_id', $this->other->id)->delete(),
        'role' => $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']),
    };
    expect($notice->shouldSend($this->organiser, 'database'))->toBeFalse();
})->with(['full', 'cancelled', 'started', 'ineligible', 'role']);

test('a queued status notice must match the latest transition even if the status later repeats', function () {
    Notification::fake();
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id);
    $id = (int) $booking->activities()->max('id');
    $old = new SessionNotice(SessionNoticeType::Approved, $this->session->id, $booking->id, $id);
    expect($old->shouldSend($this->player, 'mail'))->toBeTrue();
    app(CancelBooking::class)->execute($this->player, $this->session, $booking->id);
    expect($old->shouldSend($this->player, 'mail'))->toBeFalse();
    app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id);
    expect($old->shouldSend($this->player, 'mail'))->toBeFalse();
    $latest = new SessionNotice(SessionNoticeType::Approved, $this->session->id, $booking->id, (int) $booking->activities()->max('id'));
    expect($latest->shouldSend($this->player, 'mail'))->toBeTrue()->and($latest->shouldSend($this->other, 'mail'))->toBeFalse();
});

test('delivery rechecks current recipient membership verification and active default-group scope', function (string $case) {
    Notification::fake();
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id);
    $notice = new SessionNotice(SessionNoticeType::Approved, $this->session->id, $booking->id, (int) $booking->activities()->max('id'));
    match ($case) {
        'membership' => $this->group->memberships()->where('user_id', $this->player->id)->delete(),
        'verification' => $this->player->forceFill(['email_verified_at' => null])->save(),
        'inactive' => $this->group->update(['is_active' => false]),
        'foreign' => $this->group->update(['slug' => 'not-default']),
    };
    expect($notice->shouldSend($this->player, 'mail'))->toBeFalse();
})->with(['membership', 'verification', 'inactive', 'foreign']);

test('notification body uses group timezone current status escaped HTML and no participant directory', function () {
    Notification::fake();
    $this->session->forceFill(['title' => '<script>alert(1)</script>', 'starts_at' => CarbonImmutable::parse('2026-10-24T17:00:00Z')])->save();
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(RejectBooking::class)->execute($this->organiser, $this->session, $booking->id, '<img src=x onerror=alert(1)>');
    $notice = new SessionNotice(SessionNoticeType::Rejected, $this->session->id, $booking->id, (int) $booking->activities()->max('id'));
    $data = $notice->toArray($this->player);
    expect($data['date'])->toContain('18:00 BST')->and($data['status'])->toBe('Rejected')->and(json_encode($data))->not->toContain($this->other->email);
    $message = $notice->toMail($this->player);
    $html = view($message->view['html'], $message->viewData)->render();
    $text = view($message->view['text'], $message->viewData)->render();
    expect($html)->toContain('&lt;script&gt;')->toContain('&lt;img')->not->toContain('<script>')->not->toContain('<img src=x')
        ->and($text)->toContain('<script>alert(1)</script>')->and($data['url'])->toBe(route('sessions.show', $this->session));
});

test('real database queue defers dispatch until successful outer commit and rollback sends nothing', function () {
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    try {
        DB::transaction(function () {
            app(RequestSessionBooking::class)->execute($this->player, $this->session);
            expect(DB::table('jobs')->count())->toBe(0);
            throw new RuntimeException('Intentional rollback');
        });
    } catch (RuntimeException) {
    }
    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('notifications')->count())->toBe(0)->and(Booking::count())->toBe(0);
    DB::transaction(function () {
        app(RequestSessionBooking::class)->execute($this->player, $this->session);
        expect(DB::table('jobs')->count())->toBe(0);
    });
    expect(DB::table('jobs')->count())->toBe(4);
    processDomainNotificationQueue();
    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('notifications')->count())->toBe(2)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages()->count())->toBe(2);
});

test('real queue suppresses stale requests and delivers only the current approved status', function () {
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    $booking = app(RequestSessionBooking::class)->execute($this->player, $this->session);
    app(ApproveBooking::class)->execute($this->organiser, $this->session, $booking->id);
    expect(DB::table('jobs')->count())->toBe(6);
    processDomainNotificationQueue();
    expect($this->admin->notifications()->count())->toBe(0)->and($this->organiser->notifications()->count())->toBe(0)
        ->and($this->player->notifications()->sole()->data['kind'])->toBe('booking_approved')
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages()->count())->toBe(1);
});

test('real queue rechecks revoked organiser access before delivery', function () {
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $this->group->memberships()->where('user_id', $this->organiser->id)->update(['role' => 'player']);
    processDomainNotificationQueue();
    expect($this->admin->notifications()->count())->toBe(1)->and($this->organiser->notifications()->count())->toBe(0)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages()->count())->toBe(1);
});

test('queued notices for a deleted unreferenced recipient are discarded safely', function () {
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    app(RequestSessionBooking::class)->execute($this->player, $this->session);
    $this->actingAs($this->organiser);
    app(DeleteAccount::class)->execute($this->organiser);
    processDomainNotificationQueue();
    expect($this->organiser->fresh())->toBeNull()->and(DB::table('jobs')->count())->toBe(0)->and($this->admin->notifications()->count())->toBe(1);
});

test('inbox lists and marks only own current-group notices and ignores stored URLs', function () {
    $own = inboxFixture($this->player, $this->group, $this->session, '<script>Own update</script>');
    $other = inboxFixture($this->other, $this->group, $this->session, 'Other person notice');
    $foreignGroup = Group::factory()->create();
    $foreignSession = VolleyballSession::factory()->published()->create(['group_id' => $foreignGroup->id]);
    $foreign = inboxFixture($this->player, $foreignGroup, $foreignSession, 'Foreign group notice');
    Livewire::actingAs($this->player)->test(NotificationInbox::class)->assertSee('&lt;script&gt;Own update&lt;/script&gt;', false)
        ->assertDontSee('Other person notice')->assertDontSee('Foreign group notice')->assertDontSee('untrusted.example')
        ->call('markRead', $own)->assertSee('0 unread');
    expect($this->player->notifications()->findOrFail($own)->read_at)->not->toBeNull()->and($this->other->notifications()->findOrFail($other)->read_at)->toBeNull()
        ->and($this->player->notifications()->findOrFail($foreign)->read_at)->toBeNull();
    Livewire::actingAs($this->player)->test(NotificationInbox::class)->call('markRead', $other)->assertNotFound();
});

test('mark all read and unread filters remain scoped', function () {
    $own = inboxFixture($this->player, $this->group, $this->session, 'Own unread');
    $other = inboxFixture($this->other, $this->group, $this->session, 'Other unread');
    Livewire::actingAs($this->player)->test(NotificationInbox::class)->set('filter', 'unread')->assertSee('Own unread')->call('markAllRead')->assertDontSee('Own unread')->assertSee('No notifications match this view.');
    expect($this->player->notifications()->findOrFail($own)->read_at)->not->toBeNull()->and($this->other->notifications()->findOrFail($other)->read_at)->toBeNull();
});

test('inbox onboarding and read mutations enforce revoked group access', function () {
    inboxFixture($this->player, $this->group, $this->session, 'Secret notice');
    $component = Livewire::actingAs($this->player)->test(NotificationInbox::class);
    $this->group->memberships()->where('user_id', $this->player->id)->delete();
    $component->call('$refresh')->assertDontSee('Secret notice')->assertSee('Ask your admin');
    $component->call('markAllRead')->assertForbidden();
});

test('rolled-back session cancellation sends no individual or session cancellation notice', function () {
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    $booking = Booking::factory()->approved()->create(['volleyball_session_id' => $this->session->id, 'user_id' => $this->player->id]);
    try {
        DB::transaction(function () {
            app(CancelVolleyballSession::class)->execute($this->admin, $this->session);
            expect(DB::table('jobs')->count())->toBe(0);
            throw new RuntimeException('Intentional cancellation rollback');
        });
    } catch (RuntimeException) {
    }
    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('notifications')->count())->toBe(0)
        ->and($this->session->fresh()->status->value)->toBe('published')->and($booking->fresh()->status->value)->toBe('approved');
});
