<?php

namespace App\Console\Commands;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BootstrapGroupAdmin extends Command
{
    protected $signature = 'volleyhub:bootstrap-admin {email : Existing verified account to appoint as the first admin}';

    protected $description = 'Appoint the first admin of the seeded group; subsequent appointments use member management';

    public function handle(): int
    {
        try {
            DB::transaction(function () {
                $group = Group::where('slug', config('volleyhub.default_group_slug'))->lockForUpdate()->first();

                if (! $group || ! $group->is_active) {
                    throw ValidationException::withMessages(['group' => 'Seed an active default group before appointing its first admin.']);
                }

                if ($group->memberships()->where('role', GroupRole::Admin)->exists()) {
                    throw ValidationException::withMessages(['admin' => 'The group already has an admin. Use member management for further appointments.']);
                }

                $user = User::where('email', Str::lower(trim((string) $this->argument('email'))))
                    ->whereNotNull('email_verified_at')->lockForUpdate()->first();

                if (! $user) {
                    throw ValidationException::withMessages(['email' => 'An existing verified account is required.']);
                }

                $membership = $group->memberships()->where('user_id', $user->id)->first() ?? new GroupUser;
                $membership->forceFill(['user_id' => $user->id, 'role' => GroupRole::Admin, 'joined_at' => $membership->joined_at ?? now()]);
                $group->memberships()->save($membership);
            }, attempts: 3);
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('The first group admin is ready. Sign in and open Group members.');

        return self::SUCCESS;
    }
}
