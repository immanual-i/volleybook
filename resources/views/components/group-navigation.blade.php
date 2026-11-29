@if ($group)
    @if ($sidebar)
        <flux:sidebar.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.index')" wire:navigate>{{ __('Notifications') }}</flux:sidebar.item>
        @can('manageSessions', $group)<flux:sidebar.item icon="arrow-path" :href="route('manage.series.index')" :current="request()->routeIs('manage.series.*')" wire:navigate>{{ __('Weekly series') }}</flux:sidebar.item>@endcan
        <flux:sidebar.item icon="ticket" :href="route('bookings.mine')" :current="request()->routeIs('bookings.mine')" wire:navigate>{{ __('My bookings') }}</flux:sidebar.item>
        <flux:sidebar.item icon="calendar-days" :href="route('sessions.index')" :current="request()->routeIs('sessions.*')" wire:navigate>{{ __('Sessions') }}</flux:sidebar.item>
        @can('manageSessions', $group)<flux:sidebar.item icon="squares-2x2" :href="route('manage.overview')" :current="request()->routeIs('manage.overview')" wire:navigate>{{ __('Organiser overview') }}</flux:sidebar.item>@endcan
        @can('manageSessions', $group)<flux:sidebar.item icon="clipboard-document-list" :href="route('manage.sessions.index')" :current="request()->routeIs('manage.sessions.*')" wire:navigate>{{ __('Manage sessions') }}</flux:sidebar.item>@endcan
        @can('manageSessions', $group)<flux:sidebar.item icon="users" :href="route('manage.guests.index')" :current="request()->routeIs('manage.guests.*')" wire:navigate>{{ __('Guest players') }}</flux:sidebar.item>@endcan
        <flux:sidebar.item icon="user-group" :href="route('groups.show', $group)" :current="request()->routeIs('groups.show')" wire:navigate>{{ __('Your group') }}</flux:sidebar.item>
        @can('manageMembers', $group)
            <flux:sidebar.item icon="users" :href="route('groups.members', $group)" :current="request()->routeIs('groups.members')" wire:navigate>{{ __('Group members') }}</flux:sidebar.item>
        @endcan
    @else
        <flux:navbar.item :href="route('notifications.index')" :current="request()->routeIs('notifications.index')" wire:navigate>{{ __('Notifications') }}</flux:navbar.item>
        @can('manageSessions', $group)<flux:navbar.item :href="route('manage.series.index')" :current="request()->routeIs('manage.series.*')" wire:navigate>{{ __('Weekly series') }}</flux:navbar.item>@endcan
        <flux:navbar.item :href="route('bookings.mine')" :current="request()->routeIs('bookings.mine')" wire:navigate>{{ __('My bookings') }}</flux:navbar.item>
        <flux:navbar.item icon="calendar-days" :href="route('sessions.index')" :current="request()->routeIs('sessions.*')" wire:navigate>{{ __('Sessions') }}</flux:navbar.item>
        @can('manageSessions', $group)<flux:navbar.item :href="route('manage.overview')" :current="request()->routeIs('manage.overview')" wire:navigate>{{ __('Organiser overview') }}</flux:navbar.item>@endcan
        @can('manageSessions', $group)<flux:navbar.item :href="route('manage.sessions.index')" :current="request()->routeIs('manage.sessions.*')" wire:navigate>{{ __('Manage sessions') }}</flux:navbar.item>@endcan
        @can('manageSessions', $group)<flux:navbar.item :href="route('manage.guests.index')" :current="request()->routeIs('manage.guests.*')" wire:navigate>{{ __('Guest players') }}</flux:navbar.item>@endcan
        <flux:navbar.item icon="user-group" :href="route('groups.show', $group)" :current="request()->routeIs('groups.show')" wire:navigate>{{ __('Your group') }}</flux:navbar.item>
        @can('manageMembers', $group)
            <flux:navbar.item :href="route('groups.members', $group)" :current="request()->routeIs('groups.members')" wire:navigate>{{ __('Group members') }}</flux:navbar.item>
        @endcan
    @endif
@endif
