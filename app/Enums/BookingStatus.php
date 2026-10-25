<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Waitlisted = 'waitlisted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'teal',
            self::Rejected => 'red',
            self::Waitlisted => 'blue',
            self::Cancelled => 'zinc',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Approved, self::Waitlisted], true);
    }
}
