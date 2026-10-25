<?php

namespace App\Enums;

enum SessionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Published => 'teal',
            self::Cancelled => 'red',
            self::Completed => 'blue',
        };
    }
}
