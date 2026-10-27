@props(['booking'])
<a href="{{ route('sessions.show', $booking->session) }}" wire:navigate class="block space-y-3 rounded-xl border border-zinc-200 p-5 transition-colors hover:border-teal-600 dark:border-zinc-700">
    <div class="flex flex-wrap items-start justify-between gap-3"><h3 class="font-medium">{{ $booking->session->title }}</h3><flux:badge size="sm" :color="$booking->status->color()">{{ $booking->status === \App\Enums\BookingStatus::Approved ? __('Booking confirmed') : $booking->status->label() }}</flux:badge></div>
    <p class="text-sm text-zinc-500">{{ $booking->session->starts_at->setTimezone($booking->session->group->timezone)->format('D j M Y, H:i T') }} · {{ $booking->session->location_name }}</p>
</a>
