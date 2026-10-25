<x-layouts::app :title="__('Dashboard')">
    <div class="mx-auto w-full max-w-5xl space-y-8 py-4 sm:py-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="mb-2 text-xs font-semibold tracking-widest text-teal-700 dark:text-teal-300">{{ __('YOUR VOLLEYHUB') }}</p>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Welcome, :name.', ['name' => auth()->user()->name]) }}</h1>
                <p class="mt-3 text-zinc-600 dark:text-zinc-400">{{ __('Your account is ready. Let’s get you set up for the court.') }}</p>
            </div>
            <flux:badge color="teal" icon="check-circle">{{ __('Email verified') }}</flux:badge>
        </div>

        <div class="rounded-2xl border border-zinc-200 bg-zinc-50 px-6 py-10 sm:px-10 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="mb-6 inline-flex rounded-xl bg-teal-100 p-3 text-teal-800 dark:bg-teal-950 dark:text-teal-200"><x-app-logo-icon class="size-9" /></div>
            @if ($group && $membership)
                <div class="mb-4"><flux:badge color="teal">{{ $membership->role->label() }}</flux:badge></div>
                <h2 class="text-2xl font-semibold tracking-tight">{{ $group->name }}</h2>
                <p class="mt-3 max-w-xl leading-7 text-zinc-600 dark:text-zinc-400">{{ __('You’re part of the community. See what’s coming up on court or visit your group.') }}</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <flux:button variant="primary" :href="route('sessions.index')" wire:navigate icon="calendar-days">{{ __('Browse sessions') }}</flux:button>
                    <flux:button variant="primary" :href="route('groups.show', $group)" wire:navigate icon-trailing="arrow-right">{{ __('Your group') }}</flux:button>
                    @can('manageMembers', $group)
                        <flux:button :href="route('groups.members', $group)" wire:navigate icon="users">{{ __('Manage members') }}</flux:button>
                    @endcan
                </div>
            @else
                <h2 class="text-2xl font-semibold tracking-tight">{{ __('Join your volleyball group.') }}</h2>
                <p class="mt-3 max-w-xl leading-7 text-zinc-600 dark:text-zinc-400">{{ __('Your email is verified. Ask your group admin to add you using the email address below. Group membership is approved by an admin to keep the community private.') }}</p>
                <p class="mt-4 break-all font-medium text-teal-800 dark:text-teal-300">{{ auth()->user()->email }}</p>
                <flux:button class="mt-6" :href="route('profile.edit')" wire:navigate icon-trailing="arrow-right">{{ __('Review your profile') }}</flux:button>
            @endif
        </div>

        <section aria-labelledby="account-heading">
            <h2 id="account-heading" class="mb-4 text-lg font-semibold">{{ __('Your account') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <a href="{{ route('profile.edit') }}" wire:navigate class="group rounded-xl border border-zinc-200 p-6 transition-colors hover:border-teal-600 dark:border-zinc-700">
                    <flux:icon.user-circle class="mb-4 size-6 text-teal-700 dark:text-teal-300" />
                    <h3 class="font-semibold group-hover:text-teal-700 dark:group-hover:text-teal-300">{{ __('Player profile') }} <span aria-hidden="true">↗</span></h3>
                    <p class="mt-2 text-sm leading-6 text-zinc-500">{{ __('Keep your name and email address up to date.') }}</p>
                </a>
                <a href="{{ route('security.edit') }}" wire:navigate class="group rounded-xl border border-zinc-200 p-6 transition-colors hover:border-teal-600 dark:border-zinc-700">
                    <flux:icon.shield-check class="mb-4 size-6 text-teal-700 dark:text-teal-300" />
                    <h3 class="font-semibold group-hover:text-teal-700 dark:group-hover:text-teal-300">{{ __('Account security') }} <span aria-hidden="true">↗</span></h3>
                    <p class="mt-2 text-sm leading-6 text-zinc-500">{{ __('Manage your password and two-factor authentication.') }}</p>
                </a>
            </div>
        </section>
    </div>
</x-layouts::app>
