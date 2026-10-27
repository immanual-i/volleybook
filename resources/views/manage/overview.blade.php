<x-layouts::app :title="__('Organiser overview')">
<div class="mx-auto w-full max-w-6xl space-y-8 py-4 sm:py-8">
    <header class="flex flex-wrap items-start justify-between gap-4"><div><p class="mb-2 text-xs font-semibold tracking-widest text-teal-700 dark:text-teal-300">{{ $group->name }}</p><h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Keep the next game moving.') }}</h1><p class="mt-3 text-zinc-500">{{ __('Review requests, check available places and finish attendance.') }}</p></div><flux:button variant="primary" :href="route('manage.sessions.create')" wire:navigate icon="plus">{{ __('Create session') }}</flux:button></header>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach ([__('Future sessions') => [$upcomingCount, route('manage.sessions.index', ['status' => 'published'])], __('Pending requests') => [$totals->get('pending', 0), '#booking-review'], __('Waitlisted requests') => [$totals->get('waitlisted', 0), '#waitlist-review'], __('Future drafts') => [$draftCount, route('manage.sessions.index', ['status' => 'draft'])], __('Attendance to finish') => [$attendanceCount, '#attendance-followup']] as $label => [$count, $url])
            <a href="{{ $url }}" class="rounded-xl border border-zinc-200 p-5 hover:border-teal-600 dark:border-zinc-700"><p class="text-sm text-zinc-500">{{ $label }}</p><p class="mt-2 text-3xl font-semibold">{{ $count }}</p></a>
        @endforeach
    </div>
    <nav aria-label="{{ __('Organiser tools') }}" class="flex flex-wrap gap-3"><flux:button :href="route('manage.sessions.index')" wire:navigate>{{ __('Manage sessions') }}</flux:button><flux:button :href="route('manage.guests.index')" wire:navigate>{{ __('Guest players') }}</flux:button><flux:button :href="route('manage.sessions.index', ['view' => 'calendar'])" wire:navigate icon="calendar-days">{{ __('Management calendar') }}</flux:button></nav>

    <section id="booking-review" class="space-y-4 scroll-mt-6" aria-labelledby="booking-review-heading"><h2 id="booking-review-heading" class="text-xl font-semibold">{{ __('Requests to review') }}</h2>
        @forelse ($reviews as $session)<x-organiser-session :session="$session" action="bookings" :action-label="__('Review requests')" />@empty<p class="rounded-xl border border-dashed border-zinc-300 p-7 text-sm text-zinc-500">{{ __('No upcoming sessions have pending requests.') }}</p>@endforelse
    </section>
    <section id="waitlist-review" class="space-y-4 scroll-mt-6" aria-labelledby="waitlist-review-heading"><div class="flex flex-wrap items-center justify-between gap-3"><h2 id="waitlist-review-heading" class="text-xl font-semibold">{{ __('Waitlist places to review') }}</h2><flux:badge>{{ $vacancyCount }} {{ __('sessions') }}</flux:badge></div><p class="text-sm leading-6 text-zinc-500">{{ __('These sessions have room below their maximum and an eligible waitlisted member. Overflow above the target still needs confirmation. No one is promoted automatically.') }}</p>
        @forelse ($vacancies as $session)<x-organiser-session :session="$session" action="waitlist" :action-label="__('Review waitlist')" />@empty<p class="rounded-xl border border-dashed border-zinc-300 p-7 text-sm text-zinc-500">{{ __('No eligible waitlist vacancies to review.') }}</p>@endforelse
    </section>
    <section id="attendance-followup" class="space-y-4 scroll-mt-6" aria-labelledby="attendance-followup-heading"><h2 id="attendance-followup-heading" class="text-xl font-semibold">{{ __('Attendance to finish') }}</h2><p class="text-sm leading-6 text-zinc-500">{{ __('Started sessions with confirmed participants who have not yet been marked. Present and absent both count as recorded.') }}</p>
        @forelse ($attendanceSessions as $session)<x-organiser-session :session="$session" action="attendance" :action-label="__('Record attendance')" />@empty<p class="rounded-xl border border-dashed border-zinc-300 p-7 text-sm text-zinc-500">{{ __('All started sessions have their confirmed attendance recorded.') }}</p>@endforelse
    </section>
    <p class="text-xs leading-6 text-zinc-500">{{ __('Each section shows up to six sessions. Totals cover the whole group; use Manage sessions to find any other session. Times in :timezone.', ['timezone' => $group->timezone]) }}</p>
</div>
</x-layouts::app>
