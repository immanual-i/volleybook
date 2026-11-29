<div class="mx-auto w-full max-w-5xl space-y-8 py-4 sm:py-8">
    <div class="flex flex-wrap items-start justify-between gap-5">
        <div>
            <p class="mb-2 text-xs font-semibold tracking-widest text-teal-700 dark:text-teal-300">{{ $group->name }}</p>
            <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ $management ? __('Manage sessions') : __('See you on court.') }}</h1>
            <p class="mt-3 max-w-xl leading-7 text-zinc-600 dark:text-zinc-400">{{ $management ? __('Plan the next game. Draft a session, check the details, then publish it for your group.') : __('Find your next volleyball session, check the details, and make time for a good game.') }}</p>
        </div>
        @if ($management)
            <flux:button variant="primary" :href="route('manage.sessions.create')" wire:navigate icon="plus">{{ __('Create session') }}</flux:button>
        @elseif (auth()->user()->can('manageSessions', $group))
            <flux:button :href="route('manage.sessions.index')" wire:navigate icon="calendar-days">{{ __('Manage sessions') }}</flux:button>
        @endif
    </div>

    <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Session view') }}">
        <flux:button wire:click="changeView('list')" :variant="! $isCalendar ? 'primary' : 'outline'" :aria-pressed="! $isCalendar ? 'true' : 'false'" icon="list-bullet">{{ __('List view') }}</flux:button>
        <flux:button wire:click="changeView('calendar')" :variant="$isCalendar ? 'primary' : 'outline'" :aria-pressed="$isCalendar ? 'true' : 'false'" icon="calendar-days">{{ __('Calendar view') }}</flux:button>
    </div>
    <div class="flex flex-wrap items-end gap-4 rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900">
        @if ($isCalendar)
            <div class="w-full sm:w-48"><flux:input type="month" wire:model.live="month" :label="__('Calendar month')" min="1900-01" max="2100-12" /></div>
            <div class="flex gap-2 pb-0.5"><flux:button wire:click="goToMonth(-1)" icon="chevron-left" :aria-label="__('Previous month')" :disabled="$month === '1900-01'" wire:loading.attr="disabled" /><flux:button wire:click="goToMonth(0)" wire:loading.attr="disabled">{{ __('This month') }}</flux:button><flux:button wire:click="goToMonth(1)" icon="chevron-right" :aria-label="__('Next month')" :disabled="$month === '2100-12'" wire:loading.attr="disabled" /></div>
        @else
            <div class="w-full sm:w-40"><flux:select wire:model.live="period" :label="__('When')"><option value="upcoming">{{ __('Upcoming') }}</option><option value="past">{{ __('Past sessions') }}</option></flux:select></div>
            <div class="w-full sm:w-48"><flux:input type="date" wire:model.live="date" :label="__('Filter by date')" /></div>
        @endif
        @if ($management)
            <div class="w-full sm:w-48"><flux:select wire:model.live="series" :label="__('Weekly series')"><option value="">{{ __('All series and sessions') }}</option>@foreach ($seriesOptions as $option)<option value="{{ $option->id }}">{{ $option->title }}</option>@endforeach</flux:select></div>
            <div class="w-full sm:w-40"><flux:select wire:model.live="status" :label="__('Status')"><option value="">{{ __('All statuses') }}</option>@foreach ($statuses as $item)<option value="{{ $item->value }}">{{ $item->label() }}</option>@endforeach</flux:select></div>
        @endif
        <p class="pb-2 text-xs text-zinc-500">{{ __('Times in :timezone', ['timezone' => $group->timezone]) }}</p>
    </div>
    @if ($invalidDate)<p role="alert" class="text-sm text-red-600">{{ __('Choose a valid calendar date.') }}</p>@endif

    @if ($invalidMonth)
        <p role="alert" class="text-sm text-red-600">{{ __('Choose a valid month between January 1900 and December 2100.') }}</p>
    @elseif ($isCalendar)
        <div wire:loading.class="opacity-60"><x-session-calendar :sessions="$sessions" :month-start="$calendarMonth" :days="$calendarDays" :group="$group" :today="$today" /></div>
    @else
    <div class="space-y-4" wire:loading.class="opacity-60" aria-label="{{ __('Volleyball sessions') }}">
        @forelse ($sessions as $session)
            <div wire:key="session-{{ $session->id }}"><x-session-card :session="$session" /></div>
        @empty
            <div class="rounded-2xl border border-dashed border-zinc-300 px-6 py-16 text-center dark:border-zinc-700">
                <flux:icon.calendar-days class="mx-auto mb-5 size-8 text-teal-700 dark:text-teal-300" />
                <h2 class="text-lg font-semibold">{{ __('No sessions to show yet.') }}</h2>
                <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-zinc-500">{{ $management ? __('Create your first draft, or change the filters to find another session.') : __('Try another date, or check back when your organisers publish the next game.') }}</p>
            </div>
        @endforelse
    </div>
    {{ $sessions->links() }}
    @endif
</div>
