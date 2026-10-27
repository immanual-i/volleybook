<x-layouts::app :title="__('Dashboard')">
    <div class="mx-auto w-full max-w-6xl space-y-8 py-4 sm:py-8">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="mb-2 text-xs font-semibold tracking-widest text-teal-700 dark:text-teal-300">{{ __('YOUR VOLLEYHUB') }}</p>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Welcome, :name.', ['name' => auth()->user()->name]) }}</h1>
                <p class="mt-3 text-zinc-600 dark:text-zinc-400">{{ $group ? __('Your next game starts here. Keep track of your places on court.') : __('Your account is ready. Let’s get you set up for the court.') }}</p>
            </div>
            <flux:badge color="teal" icon="check-circle">{{ __('Email verified') }}</flux:badge>
        </header>

        @if ($group && $membership)
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-3"><span class="font-medium">{{ $group->name }}</span><flux:badge size="sm">{{ $membership->role->label() }}</flux:badge></div>
                <div class="flex flex-wrap gap-2">
                    <flux:button :href="route('bookings.mine')" wire:navigate>{{ __('My bookings') }}</flux:button>
                    <flux:button :href="route('sessions.index', ['view' => 'calendar'])" wire:navigate icon="calendar-days">{{ __('Session calendar') }}</flux:button>
                    @can('manageSessions', $group)<flux:button :href="route('manage.overview')" wire:navigate>{{ __('Organiser overview') }}</flux:button>@endcan
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                @foreach (['approved' => __('Upcoming confirmed'), 'pending' => __('Pending requests'), 'waitlisted' => __('Waitlisted requests')] as $status => $label)
                    <a href="{{ route('bookings.mine', ['status' => $status]) }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 transition-colors hover:border-teal-600 dark:border-zinc-700" aria-label="{{ $label }}: {{ $counts->get($status, 0) }}">
                        <p class="text-sm text-zinc-500">{{ $label }}</p><p class="mt-2 text-3xl font-semibold">{{ $counts->get($status, 0) }}</p>
                    </a>
                @endforeach
            </div>

            <section class="space-y-4" aria-labelledby="next-session-heading">
                <div class="flex flex-wrap items-center justify-between gap-3"><h2 id="next-session-heading" class="text-xl font-semibold">{{ __('Next session in your group') }}</h2><a href="{{ route('sessions.index') }}" wire:navigate class="text-sm text-teal-700 underline dark:text-teal-300">{{ __('Browse sessions') }}</a></div>
                @if ($nextSession)
                    @if ($nextSession->starts_at->lessThanOrEqualTo(now()))<flux:badge color="teal">{{ __('On court now') }}</flux:badge>@endif
                    <x-session-card :session="$nextSession" :heading-level="3" />
                @else
                    <p class="rounded-xl border border-dashed border-zinc-300 p-7 text-sm text-zinc-500">{{ __('No published sessions are coming up. Check back when your organisers add the next game.') }}</p>
                @endif
            </section>

            <div class="grid items-start gap-7 lg:grid-cols-2">
                <section class="space-y-4" aria-labelledby="confirmed-heading">
                    <h2 id="confirmed-heading" class="text-xl font-semibold">{{ __('Your next confirmed games') }}</h2>
                    @forelse ($confirmedBookings as $booking)<x-dashboard-booking :booking="$booking" />@empty<p class="rounded-xl border border-dashed border-zinc-300 p-7 text-sm leading-6 text-zinc-500">{{ __('No upcoming confirmed places yet. Request a session and wait for organiser approval.') }}</p>@endforelse
                </section>
                <section class="space-y-4" aria-labelledby="requests-heading">
                    <h2 id="requests-heading" class="text-xl font-semibold">{{ __('Your requests') }}</h2>
                    @forelse ($requests as $booking)<x-dashboard-booking :booking="$booking" />@empty<p class="rounded-xl border border-dashed border-zinc-300 p-7 text-sm text-zinc-500">{{ __('No upcoming pending or waitlisted requests.') }}</p>@endforelse
                </section>
            </div>

            <section class="space-y-4" aria-labelledby="attendance-heading">
                <h2 id="attendance-heading" class="text-xl font-semibold">{{ __('Your recent attendance') }}</h2>
                @forelse ($attendance as $record)
                    <a href="{{ route('sessions.show', $record->session) }}" wire:navigate class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 p-5 hover:border-teal-600 dark:border-zinc-700"><div><h3 class="font-medium">{{ $record->session->title }}</h3><p class="mt-2 text-sm text-zinc-500">{{ $record->session->starts_at->setTimezone($group->timezone)->format('D j M Y, H:i T') }}</p></div><flux:badge :color="$record->status === \App\Enums\AttendanceStatus::Present ? 'teal' : 'red'">{{ $record->status->label() }}</flux:badge></a>
                @empty<p class="rounded-xl border border-dashed border-zinc-300 p-7 text-sm text-zinc-500">{{ __('No attendance has been recorded for you yet.') }}</p>@endforelse
            </section>
        @else
            <section class="rounded-2xl border border-zinc-200 bg-zinc-50 p-6 sm:p-10 dark:border-zinc-700 dark:bg-zinc-900">
                <h2 class="text-2xl font-semibold tracking-tight">{{ __('Join your volleyball group.') }}</h2>
                <p class="mt-3 max-w-xl leading-7 text-zinc-600 dark:text-zinc-400">{{ __('Your email is verified. Ask your group admin to add you using the email address below. Group membership is approved by an admin to keep the community private.') }}</p>
                <p class="mt-4 break-all font-medium text-teal-800 dark:text-teal-300">{{ auth()->user()->email }}</p>
                <flux:button class="mt-6" :href="route('profile.edit')" wire:navigate>{{ __('Review your profile') }}</flux:button>
            </section>
        @endif

        <footer class="flex flex-wrap gap-5 border-t border-zinc-200 pt-6 text-sm dark:border-zinc-700">
            <a href="{{ route('profile.edit') }}" wire:navigate class="text-teal-700 underline dark:text-teal-300">{{ __('Player profile') }}</a>
            <a href="{{ route('security.edit') }}" wire:navigate class="text-teal-700 underline dark:text-teal-300">{{ __('Account security') }}</a>
            @if ($group)<a href="{{ route('groups.show', $group) }}" wire:navigate class="text-teal-700 underline dark:text-teal-300">{{ __('Your group') }}</a>@endif
        </footer>
    </div>
</x-layouts::app>
