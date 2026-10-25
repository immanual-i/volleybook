<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

class LocalDateTime
{
    /** Convert an exact local wall time only when it identifies one UTC instant. */
    public static function parse(string $value, string $timezone, string $field): CarbonImmutable
    {
        $wall = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, 'UTC');
        $zone = new DateTimeZone($timezone);
        $transitions = $zone->getTransitions($wall->getTimestamp() - 172800, $wall->getTimestamp() + 172800);
        $offsets = array_unique(array_column($transitions ?: [['offset' => $zone->getOffset($wall)]], 'offset'));
        $candidates = [];

        foreach ($offsets as $offset) {
            $utc = $wall->subSeconds($offset);
            if ($utc->setTimezone($timezone)->format('Y-m-d\TH:i') === $value) {
                $candidates[$utc->getTimestamp()] = $utc;
            }
        }

        if (count($candidates) !== 1) {
            throw ValidationException::withMessages([
                $field => count($candidates) === 0
                    ? 'This local time does not exist because the clocks move forward. Choose another time.'
                    : 'This local time occurs twice because the clocks move back. Choose a time outside the repeated hour.',
            ]);
        }

        return array_values($candidates)[0];
    }
}
