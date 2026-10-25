<?php

namespace App\Policies;

use App\Enums\BookingStatus;
use App\Enums\SessionStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\VolleyballSession;

class BookingPolicy
{
    public function __construct(private GroupPolicy $groups) {}

    public function create(User $user, VolleyballSession $session): bool
    {
        return $this->groups->view($user, $session->group) && $session->bookingIsOpen();
    }

    public function view(User $user, Booking $booking): bool
    {
        return $this->groups->view($user, $booking->session->group)
            && ($booking->user_id === $user->id || $this->groups->manageSessions($user, $booking->session->group));
    }

    public function review(User $user, Booking $booking): bool
    {
        return $this->groups->manageSessions($user, $booking->session->group)
            && $booking->session->status === SessionStatus::Published && $booking->session->starts_at->isFuture()
            && in_array($booking->status, [BookingStatus::Pending, BookingStatus::Waitlisted], true);
    }

    public function approve(User $user, Booking $booking): bool
    {
        return $this->review($user, $booking) && $booking->user_id !== $user->id;
    }

    public function withdraw(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id && $this->groups->view($user, $booking->session->group)
            && $booking->session->status === SessionStatus::Published && $booking->session->starts_at->isFuture()
            && $booking->status->isActive()
            && ($booking->status !== BookingStatus::Approved || $booking->session->cancellation_deadline_at->isFuture());
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $this->withdraw($user, $booking)
            || ($this->groups->manageSessions($user, $booking->session->group)
                && $booking->session->status === SessionStatus::Published && $booking->session->ends_at->isFuture()
                && $booking->status->isActive());
    }
}
