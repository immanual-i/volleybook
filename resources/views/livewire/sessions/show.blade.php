@php($timezone = $session->group->timezone)
<div class="mx-auto w-full max-w-4xl space-y-7 py-4 sm:py-8">
    <a href="{{ route('sessions.index') }}" wire:navigate class="text-sm font-medium text-teal-700 dark:text-teal-300">← {{ __('All sessions') }}</a>
    @if (session('session-message'))<p role="status" class="rounded-xl bg-teal-50 p-4 text-sm text-teal-800 dark:bg-teal-950 dark:text-teal-200">{{ session('session-message') }}</p>@endif
    <header class="space-y-4">
        <flux:badge :color="$session->status->color()">{{ $session->status->label() }}</flux:badge>
        <flux:error name="session" /><h1 class="break-words text-3xl font-semibold tracking-tight sm:text-4xl">{{ $session->title }}</h1>
        <p class="text-zinc-500">{{ $session->group->name }}</p>
    </header>
    @if ($session->status === \App\Enums\SessionStatus::Draft)
        <p class="rounded-xl border border-dashed border-zinc-300 p-4 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">{{ __('This draft is only visible to your organising team. Review the details before publishing.') }}</p>
    @elseif ($session->status === \App\Enums\SessionStatus::Cancelled)
        <p role="status" class="rounded-xl bg-red-50 p-4 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">{{ __('This session has been cancelled. Please do not travel to the venue for this session.') }}</p>
    @endif

    @if ($session->series)@can('manageSessions', $session->group)<p class="rounded-xl bg-zinc-50 p-4 text-sm leading-6 dark:bg-zinc-900">{{ __('From weekly series: :title. Editing this session changes only this occurrence.', ['title' => $session->series->title]) }} <a href="{{ route('manage.series.edit', $session->series) }}" wire:navigate class="text-teal-700 underline dark:text-teal-300">{{ __('Edit series rules') }}</a></p>@endcan @endif
    <div class="grid gap-5 sm:grid-cols-2">
        <section class="rounded-2xl border border-zinc-200 p-6 dark:border-zinc-700" aria-labelledby="session-time-heading">
            <flux:icon.calendar-days class="mb-4 size-6 text-teal-700 dark:text-teal-300" />
            <h2 id="session-time-heading" class="text-lg font-semibold">{{ $session->starts_at->setTimezone($timezone)->format('l, j F Y') }}</h2>
            <p class="mt-2 text-zinc-600 dark:text-zinc-400">{{ $session->starts_at->setTimezone($timezone)->format('H:i T') }} – {{ $session->ends_at->setTimezone($timezone)->format('H:i T') }}</p>
            @if ($session->starts_at->setTimezone($timezone)->toDateString() !== $session->ends_at->setTimezone($timezone)->toDateString())<p class="mt-2 text-sm text-zinc-500">{{ __('Ends :date', ['date' => $session->ends_at->setTimezone($timezone)->format('j F Y')]) }}</p>@endif
            <p class="mt-3 text-xs text-zinc-500">{{ $timezone }}</p>
        </section>
        <section class="rounded-2xl border border-zinc-200 p-6 dark:border-zinc-700" aria-labelledby="venue-heading">
            <flux:icon.map-pin class="mb-4 size-6 text-teal-700 dark:text-teal-300" />
            <h2 id="venue-heading" class="break-words text-lg font-semibold">{{ $session->location_name }}</h2>
            @if ($session->location_address)<p class="mt-2 whitespace-pre-line break-words text-sm leading-6 text-zinc-500">{{ $session->location_address }}</p>@endif
        </section>
    </div>

    @if ($session->description)<section class="py-2" aria-labelledby="about-heading"><h2 id="about-heading" class="text-lg font-semibold">{{ __('About this session') }}</h2><p class="mt-3 whitespace-pre-line break-words leading-7 text-zinc-600 dark:text-zinc-400">{{ $session->description }}</p></section>@endif

    <section class="space-y-4 rounded-2xl bg-zinc-50 p-6 dark:bg-zinc-900" aria-labelledby="session-rules-heading">
        <h2 id="session-rules-heading" class="text-lg font-semibold">{{ __('The session details') }}</h2>
        <dl class="grid gap-5 text-sm sm:grid-cols-2">
            <div><dt class="text-zinc-500">{{ __('Target / maximum capacity') }}</dt><dd class="mt-1 font-medium">{{ $session->target_capacity }} / {{ $session->max_capacity }} {{ __('players, including guests') }}</dd></div>
            <div><dt class="text-zinc-500">{{ __('Cancellation deadline') }}</dt><dd class="mt-1 font-medium">{{ $session->cancellation_deadline_at->setTimezone($timezone)->format('j M Y, H:i T') }}</dd></div>
            @if ($session->booking_opens_at)<div><dt class="text-zinc-500">{{ __('Booking opens') }}</dt><dd class="mt-1 font-medium">{{ $session->booking_opens_at->setTimezone($timezone)->format('j M Y, H:i T') }}</dd></div>@endif
            @if ($session->booking_closes_at)<div><dt class="text-zinc-500">{{ __('Booking closes') }}</dt><dd class="mt-1 font-medium">{{ $session->booking_closes_at->setTimezone($timezone)->format('j M Y, H:i T') }}</dd></div>@endif
        </dl>
    </section>

    @if ($session->published_at)
        <x-booking-controls :session="$session" :own-booking="$ownBooking" :confirmed="$confirmed" :pending-count="$pendingCount" :waitlist-count="$waitlistCount" />
    @endif

    <div class="flex flex-wrap gap-3">
        @can('manageSessions', $session->group)<flux:button :href="route('manage.sessions.attendance', $session)" wire:navigate icon="clipboard-document-check">{{ __('Attendance') }}</flux:button><flux:button :href="route('manage.sessions.guests', $session)" wire:navigate icon="user-group">{{ __('Session guests') }}</flux:button><flux:button :href="route('manage.sessions.bookings', $session)" wire:navigate icon="users">{{ __('Review bookings') }}</flux:button>@endcan
        @can('update', $session)<flux:button :href="route('manage.sessions.edit', $session)" wire:navigate icon="pencil-square">{{ __('Edit session') }}</flux:button>@endcan
        @can('publish', $session)<flux:modal.trigger name="publish-session"><flux:button variant="primary" icon="check">{{ __('Publish session') }}</flux:button></flux:modal.trigger>@endcan
        @can('cancel', $session)<flux:modal.trigger name="cancel-session"><flux:button variant="ghost" icon="x-mark">{{ __('Cancel session') }}</flux:button></flux:modal.trigger>@endcan
    </div>
    @can('publish', $session)
        <flux:modal name="publish-session" class="max-w-md">
            <div class="space-y-5"><flux:heading size="lg">{{ __('Ready to publish?') }}</flux:heading><p class="text-sm leading-6 text-zinc-500">{{ __('Your group members will be able to view this session. Check the date, venue and capacity before continuing.') }}</p><div class="flex justify-end gap-3"><flux:modal.close><flux:button>{{ __('Go back') }}</flux:button></flux:modal.close><flux:button variant="primary" wire:click="publish" wire:loading.attr="disabled">{{ __('Confirm publication') }}</flux:button></div></div>
        </flux:modal>
    @endcan
    @can('cancel', $session)
        <flux:modal name="cancel-session" class="max-w-md">
            <div class="space-y-5"><flux:heading size="lg">{{ __('Cancel this session?') }}</flux:heading><flux:error name="session" /><p class="text-sm leading-6 text-zinc-500">{{ __('This cannot be undone. The session stays in the history as cancelled. A draft that has never been published stays private.') }}</p><div class="flex justify-end gap-3"><flux:modal.close><flux:button>{{ __('Keep session') }}</flux:button></flux:modal.close><flux:button variant="danger" wire:click="cancel" wire:loading.attr="disabled">{{ __('Confirm cancellation') }}</flux:button></div></div>
        </flux:modal>
    @endcan
</div>
