@if ($group)
    @if ($sidebar)
        <flux:sidebar.item icon="user-group" :href="route('groups.show', $group)" :current="request()->routeIs('groups.show')" wire:navigate>{{ __('Your group') }}</flux:sidebar.item>
        @can('manageMembers', $group)
            <flux:sidebar.item icon="users" :href="route('groups.members', $group)" :current="request()->routeIs('groups.members')" wire:navigate>{{ __('Group members') }}</flux:sidebar.item>
        @endcan
    @else
        <flux:navbar.item icon="user-group" :href="route('groups.show', $group)" :current="request()->routeIs('groups.show')" wire:navigate>{{ __('Your group') }}</flux:navbar.item>
        @can('manageMembers', $group)
            <flux:navbar.item :href="route('groups.members', $group)" :current="request()->routeIs('groups.members')" wire:navigate>{{ __('Group members') }}</flux:navbar.item>
        @endcan
    @endif
@endif
