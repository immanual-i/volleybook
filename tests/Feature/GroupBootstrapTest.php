<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('default seeder creates one group and no accounts in production', function () {
    app()->instance('env', 'production');
    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
    expect(Group::count())->toBe(1)->and(User::count())->toBe(0)
        ->and(Group::sole()->timezone)->toBe('Europe/London');
});

test('bootstrap appoints only a verified account as the first group admin', function () {
    $this->seed(DatabaseSeeder::class);
    $unverified = User::factory()->unverified()->create();
    $this->artisan('volleyhub:bootstrap-admin', ['email' => $unverified->email])->assertFailed();
    $user = User::factory()->create();
    $this->artisan('volleyhub:bootstrap-admin', ['email' => $user->email])->assertSuccessful();
    expect(Group::sole()->roleFor($user))->toBe(GroupRole::Admin)
        ->and(Group::sole()->roleFor($unverified))->toBeNull();
});

test('bootstrap refuses additional admin appointments and preserves existing membership', function () {
    $this->seed(DatabaseSeeder::class);
    $first = User::factory()->create();
    $second = User::factory()->create();
    $this->artisan('volleyhub:bootstrap-admin', ['email' => $first->email])->assertSuccessful();
    $this->artisan('volleyhub:bootstrap-admin', ['email' => $second->email])->assertFailed();
    expect(Group::sole()->roleFor($second))->toBeNull();
});

test('bootstrap fails safely for missing inactive groups and missing accounts', function () {
    $user = User::factory()->create();
    $this->artisan('volleyhub:bootstrap-admin', ['email' => $user->email])->assertFailed();
    $this->seed(DatabaseSeeder::class);
    $this->artisan('volleyhub:bootstrap-admin', ['email' => 'nobody@example.com'])->assertFailed();
    Group::sole()->update(['is_active' => false]);
    $this->artisan('volleyhub:bootstrap-admin', ['email' => $user->email])->assertFailed();
    expect($user->memberships()->count())->toBe(0);
});
