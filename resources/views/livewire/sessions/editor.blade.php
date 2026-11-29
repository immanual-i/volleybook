<div class="mx-auto w-full max-w-3xl space-y-8 py-4 sm:py-8">
    <div>
        <a href="{{ route('manage.sessions.index') }}" wire:navigate class="text-sm font-medium text-teal-700 dark:text-teal-300">← {{ __('Manage sessions') }}</a>
        <h1 class="mt-4 text-3xl font-semibold tracking-tight">{{ $session ? __('Edit session') : __('Make time for a game.') }}</h1>
        <p class="mt-3 text-zinc-600 dark:text-zinc-400">{{ $session ? __('Update the details for your group.') : __('Start with a draft. It stays private to your organising team until you publish it.') }}</p>
    </div>

    @if ($session)<p class="text-sm leading-6 text-zinc-500">{{ __('Unchanged times retain their exact stored instant. New skipped or repeated clock-change times are rejected.') }}</p>@endif
    <form wire:submit="save" class="space-y-7">
        <section class="space-y-5 rounded-2xl border border-zinc-200 p-5 sm:p-7 dark:border-zinc-700" aria-labelledby="details-heading">
            <h2 id="details-heading" class="text-lg font-semibold">{{ __('The game plan') }}</h2>
            <flux:input wire:model="title" :label="__('Session title')" placeholder="Saturday evening volleyball" required maxlength="255" />
            <flux:textarea wire:model="description" :label="__('Description (optional)')" rows="3" maxlength="10000" :placeholder="__('What should your players know?')" />
            <flux:input wire:model="location_name" :label="__('Venue name')" placeholder="Community Sports Hall" required maxlength="255" />
            <flux:input wire:model="location_address" :label="__('Venue address (optional)')" maxlength="500" />
        </section>

        <section class="space-y-5 rounded-2xl border border-zinc-200 p-5 sm:p-7 dark:border-zinc-700" aria-labelledby="time-heading">
            <div><h2 id="time-heading" class="text-lg font-semibold">{{ __('Date & time') }}</h2><p class="mt-2 text-sm text-zinc-500">{{ __('Enter all times in :timezone.', ['timezone' => $group->timezone]) }}</p></div>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="starts_at" type="datetime-local" :label="__('Starts at')" required />
                <flux:input wire:model="ends_at" type="datetime-local" :label="__('Ends at')" required />
            </div>
            <p class="text-xs leading-5 text-zinc-500">{{ __('Times skipped or repeated during a clock change cannot be selected. Use a time outside the affected hour.') }}</p>
        </section>

        <section class="space-y-5 rounded-2xl border border-zinc-200 p-5 sm:p-7 dark:border-zinc-700" aria-labelledby="capacity-heading">
            <div><h2 id="capacity-heading" class="text-lg font-semibold">{{ __('Room on court') }}</h2><p class="mt-2 text-sm text-zinc-500">{{ __('The target is your usual group size. The maximum can never exceed 14 players, including guests.') }}</p></div>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="target_capacity" type="number" min="1" max="14" step="1" :label="__('Target capacity')" required />
                <flux:input wire:model="max_capacity" type="number" min="1" max="14" step="1" :label="__('Maximum capacity')" required />
            </div>
        </section>

        <section class="space-y-5 rounded-2xl border border-zinc-200 p-5 sm:p-7 dark:border-zinc-700" aria-labelledby="booking-heading">
            <div><h2 id="booking-heading" class="text-lg font-semibold">{{ __('Booking settings') }}</h2><p class="mt-2 text-sm leading-6 text-zinc-500">{{ __('Set when members can request a place and when confirmed players must cancel by.') }}</p></div>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="booking_opens_at" type="datetime-local" :label="__('Booking opens (optional)')" />
                <flux:input wire:model="booking_closes_at" type="datetime-local" :label="__('Booking closes (optional)')" />
            </div>
            <flux:input wire:model="cancellation_deadline_at" type="datetime-local" :label="__('Cancellation deadline (optional)')" />
            <p class="text-xs leading-5 text-zinc-500">{{ __('Leave the deadline blank to set it :hours hours before the session starts. A saved deadline is kept unless you change or clear it.', ['hours' => max(0, config('volleyhub.cancellation_deadline_hours'))]) }}</p>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-4 pb-8">
            <flux:button :href="$session ? route('sessions.show', $session) : route('manage.sessions.index')" wire:navigate>{{ __('Back') }}</flux:button>
            <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="save" icon="check">{{ $session ? __('Save changes') : __('Create draft') }}</flux:button>
        </div>
    </form>
</div>
