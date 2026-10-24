<?php

use App\Actions\Groups\AddVerifiedMember;
use App\Actions\Groups\ChangeMemberRole;
use App\Actions\Groups\RemoveGroupMember;
use App\Enums\GroupRole;
use App\Livewire\Groups\Members;
use App\Livewire\Groups\Overview;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->group = Group::factory()->defaultGroup()->create();
    $this->admin = User::factory()->create();
    $this->adminMembership = GroupUser::factory()->create([
        'group_id' => $this->group->id, 'user_id' => $this->admin->id, 'role' => GroupRole::Admin,
    ]);
    $this->organiser = User::factory()->create();
    $this->organiserMembership = GroupUser::factory()->create([
        'group_id' => $this->group->id, 'user_id' => $this->organiser->id, 'role' => GroupRole::Organiser,
    ]);
    $this->player = User::factory()->create();
    $this->playerMembership = GroupUser::factory()->create([
        'group_id' => $this->group->id, 'user_id' => $this->player->id,
    ]);
});

test('membership relationships use a typed pivot and permit different group roles', function () {
    $other = Group::factory()->create();
    $other->users()->attach($this->player, ['role' => GroupRole::Admin, 'joined_at' => now()]);

    expect($this->player->groups()->findOrFail($this->group->id)->pivot)->toBeInstanceOf(GroupUser::class)
        ->and($this->player->groups()->findOrFail($this->group->id)->pivot->role)->toBe(GroupRole::Player)
        ->and($this->player->groups()->findOrFail($other->id)->pivot->role)->toBe(GroupRole::Admin)
        ->and($this->group->roleFor($this->player))->toBe(GroupRole::Player);
});

test('database uniqueness prevents duplicate memberships', function () {
    GroupUser::factory()->create(['group_id' => $this->group->id, 'user_id' => $this->player->id]);
})->throws(QueryException::class);

test('default group seeding preserves settings and memberships', function () {
    $this->group->update(['name' => 'Our club', 'is_active' => false]);
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Group::count())->toBe(1)
        ->and($this->group->fresh()->name)->toBe('Our club')
        ->and($this->group->fresh()->is_active)->toBeFalse()
        ->and($this->group->memberships()->count())->toBe(3);
});

test('only verified members can view their group', function () {
    foreach ([$this->admin, $this->organiser, $this->player] as $user) {
        $this->actingAs($user)->get(route('groups.show', $this->group))->assertOk()->assertSee($this->group->name);
    }

    $this->actingAs(User::factory()->create())->get(route('groups.show', $this->group))->assertForbidden();
    $this->player->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->player)->get(route('groups.show', $this->group))->assertRedirect(route('verification.notice'));
});

test('guests must authenticate before accessing groups or members', function () {
    $this->get(route('groups.show', $this->group))->assertRedirect(route('login'));
    $this->get(route('groups.members', $this->group))->assertRedirect(route('login'));
});

test('only admins can view member contact details', function () {
    $this->actingAs($this->admin)->get(route('groups.members', $this->group))
        ->assertOk()->assertSee($this->player->email)->assertSee('Welcome a player');

    foreach ([$this->organiser, $this->player] as $user) {
        $this->actingAs($user)->get(route('groups.members', $this->group))->assertForbidden();
        $this->get(route('groups.show', $this->group))->assertDontSee($this->admin->email);
    }
});

test('group policy reserves member management for admins and organising for organisers', function () {
    expect(Gate::forUser($this->admin)->allows('manageMembers', $this->group))->toBeTrue()
        ->and(Gate::forUser($this->organiser)->allows('manageMembers', $this->group))->toBeFalse()
        ->and(Gate::forUser($this->player)->allows('manageMembers', $this->group))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('manageSessions', $this->group))->toBeTrue()
        ->and(Gate::forUser($this->organiser)->allows('manageSessions', $this->group))->toBeTrue()
        ->and(Gate::forUser($this->player)->allows('manageSessions', $this->group))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('create', Group::class))->toBeFalse()
        ->and(Gate::forUser($this->admin)->allows('delete', $this->group))->toBeFalse();
});

test('inactive and non-default groups cannot be exposed even to their own admins', function () {
    $other = Group::factory()->create(['name' => 'Private other club']);
    GroupUser::factory()->create(['group_id' => $other->id, 'user_id' => $this->admin->id, 'role' => GroupRole::Admin]);
    $this->actingAs($this->admin)->get(route('groups.show', $other))->assertForbidden();
    $this->get(route('groups.members', $other))->assertForbidden();
    expect(Gate::forUser($this->admin)->allows('manageMembers', $other))->toBeFalse();

    $this->group->update(['is_active' => false]);
    $this->get(route('groups.show', $this->group))->assertForbidden();
    $this->get(route('dashboard'))->assertOk()->assertDontSee($this->group->name)->assertDontSee($other->name);
});

test('admins admit verified users as players with a server timestamp', function () {
    $new = User::factory()->create(['email' => 'new-player@example.com']);
    $member = app(AddVerifiedMember::class)->execute($this->admin, $this->group, '  NEW-PLAYER@example.com  ');

    expect($member->role)->toBe(GroupRole::Player)
        ->and($member->user_id)->toBe($new->id)
        ->and($member->joined_at)->not->toBeNull();
});

test('adding a player rejects duplicate and unverified accounts', function () {
    $unverified = User::factory()->unverified()->create();
    $this->actingAs($this->admin);

    Livewire::test(Members::class, ['group' => $this->group])->set('email', $unverified->email)
        ->call('addMember')->assertHasErrors('email')
        ->assertSee('No verified account with that email is available.');
    Livewire::test(Members::class, ['group' => $this->group])->set('email', $this->player->email)
        ->call('addMember')->assertHasErrors('email');
    Livewire::test(Members::class, ['group' => $this->group])->set('email', 'unknown@example.com')
        ->call('addMember')->assertHasErrors('email');
    expect($this->group->memberships()->count())->toBe(3);
});

test('players and organisers cannot admit users through domain actions', function () {
    $new = User::factory()->create();
    foreach ([$this->player, $this->organiser] as $actor) {
        expect(fn () => app(AddVerifiedMember::class)->execute($actor, $this->group, $new->email))
            ->toThrow(AuthorizationException::class);
    }
    expect($this->group->memberships()->where('user_id', $new->id)->exists())->toBeFalse();
});

test('admins change roles and the next request uses the updated permission', function () {
    $this->player->load('groups');
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])
        ->call('changeRole', $this->playerMembership->id, 'organiser')->assertHasNoErrors();

    expect($this->playerMembership->fresh()->role)->toBe(GroupRole::Organiser)
        ->and(Gate::forUser($this->player)->allows('manageSessions', $this->group))->toBeTrue();
    app(ChangeMemberRole::class)->execute($this->admin, $this->group, $this->playerMembership->id, GroupRole::Player);
    expect(Gate::forUser($this->player)->allows('manageSessions', $this->group))->toBeFalse();
});

test('organisers cannot escalate themselves or modify admins', function () {
    foreach ([$this->organiserMembership, $this->adminMembership] as $member) {
        expect(fn () => app(ChangeMemberRole::class)->execute($this->organiser, $this->group, $member->id, GroupRole::Admin))
            ->toThrow(AuthorizationException::class);
    }
    expect($this->organiserMembership->fresh()->role)->toBe(GroupRole::Organiser);
});

test('last admin cannot be demoted or removed', function () {
    expect(fn () => app(ChangeMemberRole::class)->execute($this->admin, $this->group, $this->adminMembership->id, GroupRole::Player))
        ->toThrow(ValidationException::class);
    expect(fn () => app(RemoveGroupMember::class)->execute($this->admin, $this->group, $this->adminMembership->id))
        ->toThrow(ValidationException::class);
    expect($this->adminMembership->fresh()->role)->toBe(GroupRole::Admin);
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])->call('changeRole', $this->adminMembership->id, 'player')
        ->assertHasErrors('membership')->assertSee('The group must keep at least one admin. Assign another admin first.');
});

test('admins can hand over access and demote themselves when another admin exists', function () {
    app(ChangeMemberRole::class)->execute($this->admin, $this->group, $this->playerMembership->id, GroupRole::Admin);
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])->call('changeRole', $this->adminMembership->id, 'organiser')
        ->assertHasNoErrors()->assertRedirect(route('dashboard'));
    expect($this->adminMembership->fresh()->role)->toBe(GroupRole::Organiser);
});

test('invalid role input is rejected on the server', function () {
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])
        ->call('changeRole', $this->playerMembership->id, 'super-admin')->assertHasErrors('role');
    expect($this->playerMembership->fresh()->role)->toBe(GroupRole::Player);
});

test('removing a member revokes access without deleting their account', function () {
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])->call('removeMember', $this->playerMembership->id)
        ->assertHasNoErrors();
    expect(User::find($this->player->id))->not->toBeNull();
    $this->actingAs($this->player)->get(route('groups.show', $this->group))->assertForbidden();
    $this->get(route('dashboard'))->assertOk()->assertSee('Join your volleyball group.')->assertDontSee($this->group->name);
});

test('players cannot remove members through the domain action', function () {
    app(RemoveGroupMember::class)->execute($this->player, $this->group, $this->organiserMembership->id);
})->throws(AuthorizationException::class);

test('foreign membership identifiers cannot be used for role changes or removal', function () {
    $other = Group::factory()->create();
    $foreign = GroupUser::factory()->create(['group_id' => $other->id, 'role' => GroupRole::Organiser]);
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])->call('changeRole', $foreign->id, 'admin')->assertNotFound();
    Livewire::test(Members::class, ['group' => $this->group])->call('removeMember', $foreign->id)->assertNotFound();
    expect($foreign->fresh()->role)->toBe(GroupRole::Organiser);
});

test('a role revoked during a Livewire session is enforced on the next action', function () {
    $this->actingAs($this->admin);
    $component = Livewire::test(Members::class, ['group' => $this->group]);
    $this->adminMembership->forceFill(['role' => GroupRole::Player])->save();
    $component->call('changeRole', $this->playerMembership->id, 'admin')->assertForbidden();
    expect($this->playerMembership->fresh()->role)->toBe(GroupRole::Player);
});

test('the group identity cannot be changed through Livewire state', function () {
    $other = Group::factory()->create();
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])->set('group.id', $other->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('a deactivated group blocks writes from an already open management screen', function () {
    $this->actingAs($this->admin);
    $component = Livewire::test(Members::class, ['group' => $this->group]);
    $this->group->update(['is_active' => false]);
    $component->call('removeMember', $this->playerMembership->id)->assertForbidden();
    expect($this->playerMembership->fresh())->not->toBeNull();
});

test('an admin cannot use another group as the target for member admission', function () {
    $other = Group::factory()->create();
    app(AddVerifiedMember::class)->execute($this->admin, $other, $this->player->email);
})->throws(AuthorizationException::class);

test('the directory paginates scoped members and resets to the first page when searching', function () {
    GroupUser::factory()->count(16)->create(['group_id' => $this->group->id]);
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])
        ->assertViewHas('memberships', fn ($members) => $members->count() === 15 && $members->total() === 19)
        ->call('setPage', 2)
        ->assertViewHas('memberships', fn ($members) => $members->count() === 4)
        ->set('search', $this->player->email)
        ->assertViewHas('memberships', fn ($members) => $members->count() === 1 && $members->currentPage() === 1);
});

test('non-admin account deletion removes only its own memberships', function () {
    $this->actingAs($this->player);
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
    expect($this->playerMembership->fresh())->toBeNull()
        ->and($this->group->memberships()->count())->toBe(2)
        ->and($this->adminMembership->fresh()->role)->toBe(GroupRole::Admin);
});

test('membership removal during a Livewire session prevents further reads', function () {
    $this->actingAs($this->player);
    $component = Livewire::test(Overview::class, ['group' => $this->group]);
    $this->playerMembership->delete();
    $component->call('$refresh')->assertForbidden();
});

test('member search and pagination never reveal other group users', function () {
    $foreign = GroupUser::factory()->create();
    $this->actingAs($this->admin);
    Livewire::test(Members::class, ['group' => $this->group])->set('search', $foreign->user->email)
        ->assertSee('No members match your search.')->assertDontSee($foreign->user->name);
    Livewire::test(Members::class, ['group' => $this->group])->set('search', $this->player->email)
        ->assertSee($this->player->name)->assertDontSee($this->organiser->email);
});

test('unaffiliated verified users see onboarding without private group details or automatic membership', function () {
    $new = User::factory()->create();
    $this->actingAs($new)->get(route('dashboard'))->assertOk()->assertSee('Join your volleyball group.')
        ->assertSee($new->email)->assertDontSee($this->group->name)->assertDontSee(route('groups.members', $this->group));
    expect($new->memberships()->count())->toBe(0);
});

test('last admin cannot delete their account through settings', function () {
    $this->actingAs($this->admin);
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')
        ->assertHasErrors('account');
    expect($this->admin->fresh())->not->toBeNull();
    $this->assertAuthenticatedAs($this->admin);
});

test('an admin can delete their account after handing over to another admin', function () {
    app(ChangeMemberRole::class)->execute($this->admin, $this->group, $this->playerMembership->id, GroupRole::Admin);
    $this->actingAs($this->admin);
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
    expect($this->admin->fresh())->toBeNull()
        ->and($this->group->memberships()->where('role', GroupRole::Admin)->count())->toBe(1);
});
