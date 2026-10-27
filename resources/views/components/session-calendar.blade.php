@props(['sessions', 'monthStart', 'days', 'group', 'today'])
@php($byDay = $sessions->groupBy(fn ($session) => $session->starts_at->setTimezone($group->timezone)->toDateString()))
<section class="space-y-5" aria-label="{{ __('Session calendar for :month', ['month' => $monthStart->format('F Y')]) }}">
    <div><h2 class="text-xl font-semibold" aria-live="polite">{{ $monthStart->format('F Y') }}</h2><p class="mt-2 text-xs leading-6 text-zinc-500">{{ __('Sessions appear on their local start date. Places require organiser approval; confirmed totals include guests.') }}</p></div>
    <div class="hidden overflow-hidden rounded-xl border border-zinc-200 lg:block dark:border-zinc-700">
        <table class="w-full table-fixed border-collapse text-left">
            <caption class="sr-only">{{ __(':month volleyball sessions, Monday to Sunday', ['month' => $monthStart->format('F Y')]) }}</caption>
            <thead class="bg-zinc-50 dark:bg-zinc-900"><tr>@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<th scope="col" class="px-3 py-3 text-xs font-medium text-zinc-500">{{ __($weekday) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($days->chunk(7) as $week)<tr>@foreach ($week as $day)
                <td @class(['h-32 border border-zinc-100 p-2 align-top dark:border-zinc-800', 'bg-zinc-50 dark:bg-zinc-900' => $day->month !== $monthStart->month])>
                    @if ($day->month === $monthStart->month)
                        <time datetime="{{ $day->toDateString() }}" @if ($day->toDateString() === $today) aria-current="date" @endif @class(['mb-2 inline-flex size-7 items-center justify-center rounded-full text-xs', 'bg-teal-700 font-semibold text-white' => $day->toDateString() === $today])>{{ $day->day }}</time>
                        <ul class="space-y-2">@foreach ($byDay->get($day->toDateString(), collect()) as $session)<li><a href="{{ route('sessions.show', $session) }}" wire:navigate class="block space-y-1 rounded-lg border border-zinc-200 bg-white p-2 text-xs transition-colors hover:border-teal-600 dark:border-zinc-700 dark:bg-zinc-950">
                            <p class="font-semibold">{{ $session->starts_at->setTimezone($group->timezone)->format('H:i T') }}</p><p class="break-words leading-5">{{ $session->title }}</p>
                            <p class="text-zinc-500">{{ $session->status->label() }}</p><p class="text-zinc-500">{{ __(':count / :max confirmed', ['count' => $session->approved_bookings_count + $session->approved_guests_count, 'max' => $session->max_capacity]) }}</p>
                            @if ($session->ends_at->setTimezone($group->timezone)->toDateString() !== $day->toDateString())<p class="text-zinc-500">{{ __('Until :end', ['end' => $session->ends_at->setTimezone($group->timezone)->format('j M, H:i T')]) }}</p>@endif
                            @if ($own = $session->bookings->first())<p class="font-medium text-teal-700 dark:text-teal-300">{{ $own->status === \App\Enums\BookingStatus::Approved ? __('Booking confirmed') : __('Your booking: :status', ['status' => $own->status->label()]) }}</p>@endif
                        </a></li>@endforeach</ul>
                    @endif
                </td>
            @endforeach</tr>@endforeach</tbody>
        </table>
    </div>
    <div class="space-y-6 lg:hidden">@foreach ($byDay as $date => $events)<section class="space-y-3" aria-label="{{ $events->first()->starts_at->setTimezone($group->timezone)->format('l j F') }}"><h3 class="text-sm font-semibold text-teal-700 dark:text-teal-300">{{ $events->first()->starts_at->setTimezone($group->timezone)->format('l j F') }}</h3>@foreach ($events as $session)<x-session-card :session="$session" :heading-level="4" />@endforeach</section>@endforeach</div>
    @if ($sessions->isEmpty())<p class="rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500">{{ __('No sessions in this month. Try another month or switch to the list.') }}</p>@endif
</section>
