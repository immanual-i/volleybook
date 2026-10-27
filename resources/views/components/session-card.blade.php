@props(['session', 'headingLevel' => 2])
@php($confirmed = $session->approved_bookings_count + $session->approved_guests_count)
@php($local = $session->starts_at->setTimezone($session->group->timezone))
<article class="flex flex-col gap-5 rounded-2xl border border-zinc-200 bg-white p-5 sm:flex-row sm:items-center sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
    <div class="flex shrink-0 items-center gap-3 sm:block sm:w-16 sm:text-center">
        <p class="text-xs font-semibold uppercase tracking-wide text-teal-700 dark:text-teal-300">{{ $local->format('M') }}</p>
        <p class="text-3xl font-semibold tracking-tight">{{ $local->format('d') }}</p>
        <p class="text-xs text-zinc-500">{{ $local->format('D') }}</p>
    </div>
    <div class="min-w-0 flex-1">
        <div class="mb-2 flex flex-wrap items-center gap-3">
            @if ($headingLevel === 4)
            <h4 class="text-lg font-semibold tracking-tight"><a href="{{ route('sessions.show', $session) }}" wire:navigate class="hover:text-teal-700 dark:hover:text-teal-300">{{ $session->title }}</a></h4>
            @elseif ($headingLevel === 3)
            <h3 class="text-lg font-semibold tracking-tight"><a href="{{ route('sessions.show', $session) }}" wire:navigate class="hover:text-teal-700 dark:hover:text-teal-300">{{ $session->title }}</a></h3>
            @else
            <h2 class="text-lg font-semibold tracking-tight"><a href="{{ route('sessions.show', $session) }}" wire:navigate class="hover:text-teal-700 dark:hover:text-teal-300">{{ $session->title }}</a></h2>
            @endif
            <flux:badge size="sm" :color="$session->status->color()">{{ $session->status->label() }}</flux:badge>
        </div>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $local->format('H:i T') }} – {{ $session->ends_at->setTimezone($session->group->timezone)->format('H:i T') }}</p>
        @if ($local->toDateString() !== $session->ends_at->setTimezone($session->group->timezone)->toDateString())<p class="mt-1 text-xs text-zinc-500">{{ __('Ends :end', ['end' => $session->ends_at->setTimezone($session->group->timezone)->format('j M Y, H:i T')]) }}</p>@endif
        <p class="mt-1 break-words text-sm text-zinc-500">{{ $session->location_name }}</p>
        <p class="mt-3 text-xs text-zinc-500">{{ __('Target :target · Maximum :max players', ['target' => $session->target_capacity, 'max' => $session->max_capacity]) }}</p>
        <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-zinc-500">
            <span>{{ __(':count confirmed · :available below target', ['count' => $confirmed, 'available' => max(0, $session->target_capacity - $confirmed)]) }}</span>
            @if ($ownBooking = $session->bookings->first())<flux:badge size="sm" :color="$ownBooking->status->color()">{{ $ownBooking->status === \App\Enums\BookingStatus::Approved ? __('Booking confirmed') : __('Your booking: :status', ['status' => $ownBooking->status->label()]) }}</flux:badge>@endif
        </div>
    </div>
    <flux:button variant="ghost" :href="route('sessions.show', $session)" wire:navigate icon-trailing="arrow-right" :aria-label="__('View :title', ['title' => $session->title])">{{ __('View session') }}</flux:button>
</article>
