<?php

namespace App\Enums;

enum GuestParticipationStatus: string
{
    case Approved = 'approved';
    case Cancelled = 'cancelled';
}
