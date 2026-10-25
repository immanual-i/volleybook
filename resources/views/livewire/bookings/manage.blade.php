<div class="mx-auto w-full max-w-6xl space-y-7 py-4 sm:py-8">
    <header><a href="{{ route('sessions.show', $session) }}" wire:navigate class="text-sm text-teal-700 dark:text-teal-300">← {{ $session->title }}</a><h1 class="mt-4 text-3xl font-semibold tracking-tight">{{ __('Review bookings') }}</h1><p class="mt-3 text-zinc-500">{{ $session->starts_at->setTimezone($session->group->timezone)->format('D j M Y, H:i T') }} · {{ $session->location_name }}</p></header>
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700"><p class="text-sm text-zinc-500">{{ __('Confirmed / maximum') }}</p><p class="mt-2 text-3xl font-semibold">{{ $confirmed }} <span class="text-lg text-zinc-400">/ {{ $session->max_capacity }}</span></p><p class="mt-2 text-xs text-zinc-500">{{ __('Normal target: :target', ['target' => $session->target_capacity]) }}</p></div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700"><p class="text-sm text-zinc-500">{{ __('Awaiting review') }}</p><p class="mt-2 text-3xl font-semibold">{{ $pendingCount }}</p></div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700"><p class="text-sm text-zinc-500">{{ __('On the waitlist') }}</p><p class="mt-2 text-3xl font-semibold">{{ $waitlistCount }}</p><p class="mt-2 text-xs text-zinc-500">{{ __('Manual approval, ordered by waitlist entry.') }}</p></div>
    </div>
    <div class="max-w-xs"><flux:select wire:model.live="status" :label="__('Booking status')"><option value="">{{ __('All bookings') }}</option>@foreach ($statuses as $item)<option value="{{ $item->value }}">{{ $item->label() }}</option>@endforeach</flux:select></div>
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="w-full text-left text-sm"><caption class="sr-only">{{ __('Group-scoped booking review for :title', ['title' => $session->title]) }}</caption><thead class="bg-zinc-50 text-xs text-zinc-500 dark:bg-zinc-900"><tr><th scope="col" class="px-5 py-4">{{ __('Player') }}</th><th scope="col" class="px-5 py-4">{{ __('Status') }}</th><th scope="col" class="hidden px-5 py-4 lg:table-cell">{{ __('Requested / waitlisted') }}</th><th scope="col" class="px-5 py-4">{{ __('Actions') }}</th></tr></thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse ($bookings as $booking)
                    <tr wire:key="booking-{{ $booking->id }}-{{ $booking->status->value }}"><td class="px-5 py-4"><p class="font-medium">{{ $booking->user->name }}</p><p class="mt-1 break-all text-xs text-zinc-500">{{ $booking->user->email }}</p>@if (! $booking->user->hasVerifiedEmail() || $booking->user->memberships->isEmpty())<p class="mt-2 text-xs text-amber-700">{{ __('Not currently eligible for approval') }}</p>@endif</td><td class="px-5 py-4"><flux:badge :color="$booking->status->color()">{{ $booking->status->label() }}</flux:badge></td><td class="hidden px-5 py-4 text-xs text-zinc-500 lg:table-cell">{{ ($booking->waitlisted_at ?? $booking->created_at)->setTimezone($session->group->timezone)->format('j M, H:i:s') }}</td>
                        <td class="px-5 py-4"><div class="flex flex-wrap gap-2">
                            @if ($session->status === \App\Enums\SessionStatus::Published && $session->starts_at->isFuture() && in_array($booking->status, [\App\Enums\BookingStatus::Pending, \App\Enums\BookingStatus::Waitlisted], true))
                                @if ($booking->user_id !== auth()->id())<flux:button size="sm" variant="primary" wire:click="openReview({{ $booking->id }}, 'approve')">{{ __('Approve') }}</flux:button>@else<span class="text-xs text-zinc-500">{{ __('Another organiser must approve your request.') }}</span>@endif
                                <flux:button size="sm" wire:click="openReview({{ $booking->id }}, 'reject')">{{ __('Reject') }}</flux:button>
                                @if ($booking->status === \App\Enums\BookingStatus::Pending)<flux:button size="sm" variant="ghost" wire:click="openReview({{ $booking->id }}, 'waitlist')">{{ __('Waitlist') }}</flux:button>@endif
                            @endif
                            @if ($session->status === \App\Enums\SessionStatus::Published && $session->ends_at->isFuture() && $booking->status->isActive())<flux:button size="sm" variant="ghost" wire:click="openReview({{ $booking->id }}, 'cancel')">{{ __('Cancel') }}</flux:button>@endif
                        </div></td></tr>
                @empty<tr><td colspan="4" class="px-6 py-12 text-center text-zinc-500">{{ __('No bookings with this status.') }}</td></tr>@endforelse
            </tbody>
        </table>
    </div>
    {{ $bookings->links() }}
    <section class="space-y-4 pt-3" aria-labelledby="activity-heading"><h2 id="activity-heading" class="text-lg font-semibold">{{ __('Recent booking activity') }}</h2><div class="space-y-3">@forelse ($activities as $activity)<div class="rounded-xl border border-zinc-200 px-5 py-4 text-sm dark:border-zinc-700"><p><span class="font-medium">{{ $activity->booking->user->name }}</span> · {{ $activity->from_status?->label() ?? __('New request') }} → {{ $activity->to_status->label() }}</p><p class="mt-1 text-xs text-zinc-500">{{ $activity->actor->name }} · {{ $activity->created_at->setTimezone($session->group->timezone)->format('j M Y, H:i:s') }}</p>@if ($activity->overflow_authorized)<p class="mt-2 text-xs text-amber-700">{{ __('Explicit overflow approval') }}</p>@endif @if ($activity->waitlist_override)<p class="mt-2 text-xs text-amber-700">{{ __('Explicit waitlist priority override') }}</p>@endif @if ($activity->reason)<p class="mt-2 break-words text-zinc-600 dark:text-zinc-400">{{ $activity->reason }}</p>@endif</div>@empty<p class="text-sm text-zinc-500">{{ __('Booking changes will be recorded here.') }}</p>@endforelse</div></section>
    <flux:modal name="review-booking" class="max-w-lg">
        @if ($selected)
            <form wire:submit="review" class="space-y-5">
                <flux:heading size="lg">{{ ucfirst($decision) }} · {{ $selected->user->name }}</flux:heading>
                <p class="text-sm leading-6 text-zinc-500">{{ __(':count confirmed; normal target :target, absolute maximum :max.', ['count' => $confirmed, 'target' => $session->target_capacity, 'max' => $session->max_capacity]) }}</p>
                <flux:error name="booking" />
                @if ($decision === 'approve')
                    <flux:checkbox wire:model="overflow" :label="__('I explicitly approve an overflow place above the normal target. This never permits exceeding the maximum.')" />
                    <flux:error name="overflow" />
                    <flux:checkbox wire:model="waitlistOverride" :label="__('I explicitly override an earlier eligible waitlisted player. A reason is required.')" />
                    <flux:error name="waitlist_override" />
                    <p class="text-xs leading-5 text-zinc-500">{{ __('The first eligible waitlisted player has priority. Cancelling a place does not automatically approve anyone.') }}</p>
                @endif
                @if ($decision !== 'waitlist')<flux:textarea wire:model="reason" :label="$decision === 'cancel' ? __('Cancellation reason (required)') : __('Reason / message')" maxlength="1000" rows="3" />@endif
                <div class="flex justify-end gap-3"><flux:modal.close><flux:button>{{ __('Go back') }}</flux:button></flux:modal.close><flux:button type="submit" variant="primary" wire:loading.attr="disabled">{{ __('Confirm decision') }}</flux:button></div>
            </form>
        @endif
    </flux:modal>
</div>
