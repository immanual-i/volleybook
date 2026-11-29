<?php

namespace App\Listeners;

use App\Enums\BookingStatus;
use App\Enums\SessionNoticeType;
use App\Events\BookingChanged;
use App\Models\Booking;
use App\Notifications\SessionNotice;

class NotifyBookingChange
{
    public function handle(BookingChanged $event): void
    {
        $booking = Booking::with(['session.group', 'user'])->where('volleyball_session_id', $event->sessionId)->find($event->bookingId);
        if (! $booking || $booking->session->group_id !== $event->groupId || $booking->user_id !== $event->playerId) {
            return;
        }
        $kind = match ($event->status) {
            BookingStatus::Pending => SessionNoticeType::Requested, BookingStatus::Approved => SessionNoticeType::Approved,
            BookingStatus::Rejected => SessionNoticeType::Rejected, BookingStatus::Waitlisted => SessionNoticeType::Waitlisted, BookingStatus::Cancelled => SessionNoticeType::Cancelled
        };
        $notice = new SessionNotice($kind, $event->sessionId, $booking->id, $event->activityId);
        $recipients = $event->status === BookingStatus::Pending ? $booking->session->group->organisers()->get() : collect([$booking->user]);
        foreach ($recipients as $recipient) {
            if ($notice->shouldSend($recipient, 'mail')) {
                $recipient->notify($notice);
            }
        }
    }
}
