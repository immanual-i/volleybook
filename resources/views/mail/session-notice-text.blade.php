VolleyHub

{!! $heading !!}
{!! $title !!}
{!! $date !!}
Status: {!! $status !!}
@if ($reason)Organiser message: {!! $reason !!}@endif
@if ($kind === 'waitlist_vacancy')An organiser must review the next eligible waitlisted player. No place is assigned automatically.@endif

View session: {!! $url !!}
