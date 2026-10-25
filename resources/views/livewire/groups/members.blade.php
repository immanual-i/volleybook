<div class="mx-auto w-full max-w-6xl space-y-8 py-4 sm:py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('groups.show', $group) }}" wire:navigate class="text-sm font-medium text-teal-700 dark:text-teal-300">← {{ $group->name }}</a>
            <h1 class="mt-3 text-3xl font-semibold tracking-tight">{{ __('Group members') }}</h1>
            <p class="mt-3 text-zinc-600 dark:text-zinc-400">{{ __('Good people, good games. Manage who’s part of your community.') }}</p>
        </div>
        <flux:badge color="teal" icon="shield-check">{{ __('Admin access') }}</flux:badge>
    </div>

    <section class="rounded-2xl border border-zinc-200 bg-zinc-50 p-6 dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="add-member-heading">
        <h2 id="add-member-heading" class="text-lg font-semibold">{{ __('Welcome a player') }}</h2>
        <p class="mt-2 text-sm leading-6 text-zinc-500">{{ __('Ask the player to register and verify their email first. New members always join as players; you can change their role below.') }}</p>
        <form wire:submit="addMember" class="mt-5 flex flex-col items-start gap-3 sm:flex-row sm:items-end">
            <div class="w-full sm:max-w-md">
                <flux:input wire:model="email" type="email" :label="__('Player email')" placeholder="player@example.com" required maxlength="255" autocomplete="off" />
            </div>
            <flux:button variant="primary" type="submit" icon="plus" wire:loading.attr="disabled" wire:target="addMember">{{ __('Add player') }}</flux:button>
        </form>
    </section>

    <section aria-labelledby="directory-heading" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 id="directory-heading" class="text-lg font-semibold">{{ __('Member directory') }} <span class="ml-1 text-sm font-normal text-zinc-500">({{ $memberships->total() }})</span></h2>
            <div class="w-full sm:max-w-xs">
                <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" :aria-label="__('Search group members')" :placeholder="__('Search name or email')" maxlength="100" />
            </div>
        </div>

        <flux:error name="membership" />
        <flux:error name="role" />

        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{{ __('Members of :group. Only admins can view contact details or change roles.', ['group' => $group->name]) }}</caption>
                <thead class="border-b border-zinc-200 bg-zinc-50 text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900">
                    <tr><th scope="col" class="px-5 py-4 font-medium">{{ __('Player') }}</th><th scope="col" class="px-5 py-4 font-medium">{{ __('Role') }}</th><th scope="col" class="hidden px-5 py-4 font-medium lg:table-cell">{{ __('Joined') }}</th><th scope="col" class="px-5 py-4 font-medium"><span class="sr-only">{{ __('Actions') }}</span></th></tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @forelse ($memberships as $member)
                        <tr wire:key="membership-{{ $member->id }}-{{ $member->role->value }}">
                            <td class="px-5 py-4">
                                <div class="font-medium">{{ $member->user->name }} @if ($member->user_id === auth()->id())<span class="text-xs font-normal text-zinc-500">({{ __('you') }})</span>@endif</div>
                                <div class="mt-1 break-all text-xs text-zinc-500">{{ $member->user->email }}</div>
                                @unless ($member->user->hasVerifiedEmail())<p class="mt-1 text-xs text-amber-700">{{ __('Email verification needed') }}</p>@endunless
                            </td>
                            <td class="px-5 py-4">
                                <div x-data="{ role: @js($member->role->value) }" class="flex flex-wrap items-center gap-2">
                                    <select x-model="role" wire:loading.attr="disabled" aria-label="{{ __('Role for :name', ['name' => $member->user->name]) }}" class="min-w-28 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                                        @foreach ($roles as $role)<option value="{{ $role->value }}" @selected($role === $member->role)>{{ $role->label() }}</option>@endforeach
                                    </select>
                                    <flux:button x-cloak x-show="role !== @js($member->role->value)" size="sm" variant="filled" x-on:click="if (window.confirm(@js(__('Change this member’s role? Their permissions will update immediately.')))) $wire.changeRole({{ $member->id }}, role)" wire:loading.attr="disabled">{{ __('Save role') }}</flux:button>
                                </div>
                            </td>
                            <td class="hidden px-5 py-4 text-zinc-500 lg:table-cell">{{ $member->joined_at->timezone($group->timezone)->format('j M Y') }}</td>
                            <td class="px-4 py-4 text-right">
                                <flux:button variant="ghost" size="sm" icon="user-minus" wire:click="removeMember({{ $member->id }})" wire:confirm="{{ __('Remove this member from the group? They will lose group access. Their account will remain available.') }}" wire:loading.attr="disabled" :aria-label="__('Remove :name from group', ['name' => $member->user->name])">{{ __('Remove') }}</flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-6 py-12 text-center text-zinc-500">{{ __('No members match your search. Try another name or email.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $memberships->links() }}
        <p class="text-xs leading-6 text-zinc-500">{{ __('Admins manage membership. Organisers manage sessions. Players request bookings for organiser approval. Every group must keep at least one admin.') }}</p>
    </section>
</div>
