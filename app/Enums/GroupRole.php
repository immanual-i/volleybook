<?php

namespace App\Enums;

enum GroupRole: string
{
    case Admin = 'admin';
    case Organiser = 'organiser';
    case Player = 'player';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Organiser => 'Organiser',
            self::Player => 'Player',
        };
    }

    public function canOrganise(): bool
    {
        return $this === self::Admin || $this === self::Organiser;
    }
}
