<div class="mx-auto w-full max-w-5xl space-y-8 py-4 sm:py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="mb-2 text-xs font-semibold tracking-widest text-teal-700 dark:text-teal-300">{{ __('YOUR VOLLEYBALL COMMUNITY') }}</p>
            <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ $group->name }}</h1>
            <p class="mt-3 max-w-xl leading-7 text-zinc-600 dark:text-zinc-400">{{ $group->description }}</p>
        </div>
        <flux:badge color="teal" icon="user-group">{{ $role->label() }}</flux:badge>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
            <p class="text-sm text-zinc-500">{{ __('Group members') }}</p>
            <p class="mt-2 text-3xl font-semibold">{{ $memberCount }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
            <p class="text-sm text-zinc-500">{{ __('Admins & organisers') }}</p>
            <p class="mt-2 text-3xl font-semibold">{{ $organiserCount }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
            <p class="text-sm text-zinc-500">{{ __('Group timezone') }}</p>
            <p class="mt-3 text-lg font-medium">{{ $group->timezone }}</p>
        </div>
    </div>

    <section class="rounded-2xl bg-teal-50 p-6 sm:p-8 dark:bg-teal-950" aria-labelledby="membership-heading">
        <h2 id="membership-heading" class="text-xl font-semibold">{{ __('Your place in the group') }}</h2>
        <p class="mt-3 max-w-2xl leading-7 text-zinc-600 dark:text-zinc-300">
            @if ($role === \App\Enums\GroupRole::Admin)
                {{ __('You help keep the community running. Add verified players, manage membership, and choose who can organise games.') }}
            @elseif ($role === \App\Enums\GroupRole::Organiser)
                {{ __('You’re part of the organising team. Create sessions and publish them for your group. Membership and roles are managed by group admins.') }}
            @else
                {{ __('You’re a member of the club. Browse published sessions and check the date and venue. Booking requests will be available soon.') }}
            @endif
        </p>
        <div class="mt-6 flex flex-wrap gap-3">
            <flux:button :href="route('sessions.index')" wire:navigate>{{ __('Browse sessions') }}</flux:button>
            @can('manageSessions', $group)<flux:button :href="route('manage.sessions.index')" wire:navigate icon="calendar-days">{{ __('Manage sessions') }}</flux:button>@endcan
        </div>
        @can('manageMembers', $group)
            <flux:button variant="primary" class="mt-6" :href="route('groups.members', $group)" wire:navigate icon-trailing="arrow-right">{{ __('Manage members') }}</flux:button>
        @endcan
    </section>

    <p class="text-sm leading-6 text-zinc-500">{{ __('This is a private group. Players need a verified account and an admin’s approval to become members.') }}</p>
</div>
