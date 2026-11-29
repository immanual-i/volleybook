<?php

namespace App\Enums;

enum SessionNoticeType: string
{
    case Requested = 'booking_requested';
    case Approved = 'booking_approved';
    case Rejected = 'booking_rejected';
    case Waitlisted = 'booking_waitlisted';
    case Cancelled = 'booking_cancelled';
    case SessionCancelled = 'session_cancelled';
    case Vacancy = 'waitlist_vacancy';

    public function heading(): string
    {
        return match ($this) {
            self::Requested => 'New booking request', self::Approved => 'Your booking was approved', self::Rejected => 'Your booking was rejected',
            self::Waitlisted => 'Your booking is waitlisted', self::Cancelled => 'Your booking was cancelled', self::SessionCancelled => 'Session cancelled', self::Vacancy => 'Waitlist place available for review'
        };
    }

    public function bookingStatus(): ?BookingStatus
    {
        return match ($this) {
            self::Requested => BookingStatus::Pending, self::Approved => BookingStatus::Approved, self::Rejected => BookingStatus::Rejected,
            self::Waitlisted => BookingStatus::Waitlisted, self::Cancelled => BookingStatus::Cancelled, default => null
        };
    }
}
