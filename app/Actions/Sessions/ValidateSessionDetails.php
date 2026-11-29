<?php

namespace App\Actions\Sessions;

use App\Models\Group;
use App\Models\VolleyballSession;
use App\Support\LocalDateTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ValidateSessionDetails
{
    /**
     * Input date strings are minute-precision local times in the trusted group's timezone.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(Group $group, array $input, ?VolleyballSession $existing = null): array
    {
        $input = Arr::only($input, ['title', 'description', 'location_name', 'location_address', 'starts_at', 'ends_at', 'target_capacity', 'max_capacity', 'booking_opens_at', 'booking_closes_at', 'cancellation_deadline_at']);

        foreach ($input as $key => $value) {
            if (is_string($value)) {
                $input[$key] = trim($value) === '' ? null : trim($value);
            }
        }

        $input += ['target_capacity' => 12, 'max_capacity' => 14, 'description' => null, 'location_address' => null, 'booking_opens_at' => null, 'booking_closes_at' => null, 'cancellation_deadline_at' => null];
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'location_name' => ['required', 'string', 'max:255'],
            'location_address' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'target_capacity' => ['required', 'integer', 'min:1', 'max:14', 'lte:max_capacity'],
            'max_capacity' => ['required', 'integer', 'min:1', 'max:14'],
            'booking_opens_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'booking_closes_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'cancellation_deadline_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ])->validate();

        foreach (['starts_at', 'ends_at', 'booking_opens_at', 'booking_closes_at', 'cancellation_deadline_at'] as $field) {
            // An unchanged wall time has a known instant, including a generated end in a repeated hour.
            $known = $existing?->{$field};
            $data[$field] = $data[$field] === null ? null
                : ($known && $known->setTimezone($group->timezone)->format('Y-m-d\TH:i') === $data[$field]
                    ? $known : LocalDateTime::parse($data[$field], $group->timezone, $field));
        }

        /** @var CarbonImmutable $start */
        $start = $data['starts_at'];
        if (! $start->isFuture()) {
            throw ValidationException::withMessages(['starts_at' => 'The session must start in the future.']);
        }
        if ($data['ends_at']->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['ends_at' => 'The end must be later than the start.']);
        }
        if ($data['booking_opens_at']?->greaterThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['booking_opens_at' => 'Booking must open before the session starts.']);
        }
        if ($data['booking_closes_at']?->greaterThan($start)) {
            throw ValidationException::withMessages(['booking_closes_at' => 'Booking must close no later than the session starts.']);
        }
        if ($data['booking_opens_at'] && $data['booking_closes_at'] && $data['booking_opens_at']->greaterThanOrEqualTo($data['booking_closes_at'])) {
            throw ValidationException::withMessages(['booking_closes_at' => 'Booking must close after it opens.']);
        }
        $data['cancellation_deadline_at'] ??= $start->subHours(max(0, (int) config('volleyhub.cancellation_deadline_hours')));
        if ($data['cancellation_deadline_at']->greaterThan($start)) {
            throw ValidationException::withMessages(['cancellation_deadline_at' => 'The cancellation deadline cannot be after the session starts.']);
        }

        return $data;
    }
}
