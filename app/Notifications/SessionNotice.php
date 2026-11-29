<?php

namespace App\Notifications;

use App\Enums\BookingStatus;
use App\Enums\SessionNoticeType;
use App\Enums\SessionStatus;
use App\Models\User;
use App\Models\VolleyballSession;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\Gate;

#[DeleteWhenMissingModels]
class SessionNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly SessionNoticeType $kind, public readonly int $sessionId, public readonly ?int $bookingId = null, public readonly ?int $activityId = null)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        $recipient = User::find($notifiable->id);
        $session = VolleyballSession::with('group')->find($this->sessionId);
        if (! $recipient || ! $session || ! Gate::forUser($recipient)->allows('view', $session->group)) {
            return false;
        }
        if ($this->kind === SessionNoticeType::SessionCancelled) {
            return $session->status === SessionStatus::Cancelled && $session->published_at !== null
                && (Gate::forUser($recipient)->allows('manageSessions', $session->group)
                    || $session->bookings()->where('user_id', $recipient->id)->where('status', BookingStatus::Cancelled)->exists());
        }
        if ($this->kind === SessionNoticeType::Vacancy) {
            return $session->status === SessionStatus::Published && $session->starts_at->isFuture()
                && Gate::forUser($recipient)->allows('manageSessions', $session->group) && $session->confirmedCount() < $session->max_capacity
                && $session->bookings()->where('status', BookingStatus::Waitlisted)->whereHas('user', fn ($query) => $query->whereNotNull('email_verified_at')
                    ->whereHas('memberships', fn ($members) => $members->where('group_id', $session->group_id)))->exists();
        }
        $booking = $session->bookings()->with('user')->find($this->bookingId);
        if (! $booking || $booking->status !== $this->kind->bookingStatus() || $session->status !== SessionStatus::Published
            || $this->activityId === null || (int) $booking->activities()->max('id') !== $this->activityId) {
            return false;
        }
        if ($this->kind === SessionNoticeType::Requested) {
            return $session->starts_at->isFuture() && $recipient->id !== $booking->user_id
                && Gate::forUser($recipient)->allows('manageSessions', $session->group)
                && $booking->user->hasVerifiedEmail() && $session->group->roleFor($booking->user) !== null;
        }

        return $recipient->id === $booking->user_id;
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        $session = VolleyballSession::with('group')->findOrFail($this->sessionId);
        $booking = $this->bookingId === null ? $session->bookings()->where('user_id', $notifiable->id)->first() : $session->bookings()->find($this->bookingId);

        return ['group_id' => $session->group_id, 'session_id' => $session->id, 'kind' => $this->kind->value, 'heading' => $this->kind->heading(),
            'title' => $session->title, 'date' => $session->starts_at->setTimezone($session->group->timezone)->format('D j M Y, H:i T').' ('.$session->group->timezone.')',
            'status' => $booking?->status->label() ?? $session->status->label(),
            'reason' => $this->kind === SessionNoticeType::Rejected ? $booking?->rejection_reason : null,
            'url' => route('sessions.show', $session)];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)->subject('VolleyHub: '.$this->kind->heading())->view(['html' => 'mail.session-notice', 'text' => 'mail.session-notice-text'], $this->toArray($notifiable));
    }
}
