<?php

return [
    // Only this seeded group is exposed in the initial private-group release.
    'recurrence_weeks' => (int) env('VOLLEYHUB_RECURRENCE_WEEKS', 8),
    'default_group_slug' => 'volleyhub',
    'cancellation_deadline_hours' => (int) env('VOLLEYHUB_CANCELLATION_DEADLINE_HOURS', 12),
];
