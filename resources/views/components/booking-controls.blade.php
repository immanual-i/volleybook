@props(['session', 'ownBooking', 'confirmed', 'pendingCount', 'waitlistCount'])
<section class="space-y-5 rounded-2xl border border-teal-800/20 bg-teal-50 p-6 dark:bg-teal-950" aria-labelledby="booking-heading">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div><h2 id="booking-heading" class="text-xl font-semibold">{{ __('Your place on court') }}</h2><p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">{{ __(':confirmed confirmed · :pending pending · :waitlist waitlisted', ['confirmed' => $confirmed, 'pending' => $pendingCount, 'waitlist' => $waitlistCount]) }}</p></div>
        @if ($ownBooking)<flux:badge :color="$ownBooking->status->color()">{{ $ownBooking->status === \App\Enums\BookingStatus::Approved ? __('Booking confirmed') : $ownBooking->status->label() }}</flux:badge>@endif
    </div>
    <p class="text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ __('Places are confirmed by an organiser. Pending and waitlisted requests do not reserve a place.') }}</p>
    @if ($ownBooking?->status === \App\Enums\BookingStatus::Rejected && $ownBooking->rejection_reason)<p class="text-sm">{{ __('Organiser’s message:') }} {{ $ownBooking->rejection_reason }}</p>@endif
    <flux:error name="booking" />
    <div class="flex flex-wrap items-center gap-3">
        @if (! $ownBooking?->status->isActive())
            @can('create', [\App\Models\Booking::class, $session])
                <flux:button variant="primary" wire:click="requestBooking" wire:loading.attr="disabled" wire:target="requestBooking">{{ __('Request to Join') }}</flux:button>
                @if ($confirmed >= $session->max_capacity)<p class="text-xs text-zinc-500">{{ __('The session is full. An organiser can move your request to the waitlist.') }}</p>@endif
            @else
                <span class="text-sm font-medium text-zinc-600 dark:text-zinc-300">{{ __('Booking closed') }}</span>
            @endcan
        @elseif ($ownBooking->status === \App\Enums\BookingStatus::Pending)
            <span class="text-sm font-medium">{{ __('Request pending organiser review') }}</span>
        @elseif ($ownBooking->status === \App\Enums\BookingStatus::Waitlisted)
            <span class="text-sm font-medium">{{ __('On the waitlist — no place reserved yet') }}</span>
        @endif
        @if ($ownBooking)
            @can('withdraw', $ownBooking)
                <flux:modal.trigger name="withdraw-booking"><flux:button variant="ghost">{{ $ownBooking->status === \App\Enums\BookingStatus::Approved ? __('Cancel booking') : __('Cancel request') }}</flux:button></flux:modal.trigger>
                <flux:modal name="withdraw-booking" class="max-w-md"><div class="space-y-5"><flux:heading size="lg">{{ __('Cancel your place request?') }}</flux:heading><p class="text-sm leading-6 text-zinc-500">{{ __('An approved place will be released. Waitlisted players will stay in their existing order; an organiser reviews the next approval.') }}</p><div class="flex justify-end gap-3"><flux:modal.close><flux:button>{{ __('Keep booking') }}</flux:button></flux:modal.close><flux:button variant="danger" wire:click="withdrawBooking" wire:loading.attr="disabled">{{ __('Confirm cancellation') }}</flux:button></div></div></flux:modal>
            @else
                @if ($ownBooking->status === \App\Enums\BookingStatus::Approved && $session->starts_at->isFuture())<p class="text-xs text-zinc-500">{{ __('The cancellation deadline has passed. Contact an organiser if you cannot attend.') }}</p>@endif
            @endcan
        @endif
    </div>
</section>
