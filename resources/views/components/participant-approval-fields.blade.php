<div class="space-y-4">
    <flux:error name="booking" />
    <flux:checkbox wire:model="overflow" :label="__('I explicitly approve an overflow place above the normal target. The maximum still applies.')" />
    <flux:error name="overflow" />
    <flux:checkbox wire:model="waitlistOverride" :label="__('I explicitly override the eligible player waitlist. A reason is required.')" />
    <flux:error name="waitlist_override" />
    <flux:textarea wire:model="reason" :label="__('Reason / message')" maxlength="1000" rows="2" />
    <p class="text-xs leading-5 text-zinc-500">{{ __('Guests share capacity with registered players. An eligible waitlisted player has priority even below the normal target.') }}</p>
</div>
