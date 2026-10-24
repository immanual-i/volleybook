<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('unverified accounts cannot open the dashboard but can correct their profile', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $this->get(route('profile.edit'))->assertOk();
});

test('registration sends verification and never accepts privileged attributes', function () {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'New Player',
        'email' => 'new@volleyhub.test',
        'password' => 'long-enough-password',
        'password_confirmation' => 'long-enough-password',
        'email_verified_at' => now(),
        'role' => 'admin',
        'group_id' => 1,
    ])->assertSessionHasNoErrors();

    $user = User::sole();
    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and(Hash::check('long-enough-password', $user->password))->toBeTrue()
        ->and($user->getAttributes())->not->toHaveKey('role');
    Notification::assertSentTo($user, VerifyEmail::class);
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
});

test('registration rejects duplicate email and mismatched passwords', function () {
    $user = User::factory()->create();

    $this->post(route('register.store'), [
        'name' => 'Duplicate Player',
        'email' => $user->email,
        'password' => 'password',
        'password_confirmation' => 'different-password',
    ])->assertSessionHasErrors(['email', 'password']);

    expect(User::count())->toBe(1);
});

test('registration is limited by IP without throttling the registration page', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('register.store'), [])->assertSessionHasErrors();
    }

    $this->post(route('register.store'), [])->assertTooManyRequests();
    $this->get(route('register'))->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.25'])
        ->post(route('register.store'), [])->assertSessionHasErrors();
});

test('login attempts are throttled', function () {
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
        ->assertTooManyRequests();
});

test('expired verification links cannot verify an account', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($url)->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('verification notifications can be resent and are throttled', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->post(route('verification.send'))->assertRedirect();
    }

    $this->post(route('verification.send'))->assertTooManyRequests();
    Notification::assertSentToTimes($user, VerifyEmail::class, 6);
});

test('dashboard escapes user content and provides real account links', function () {
    $user = User::factory()->create(['name' => '<script>alert(1)</script>']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Email verified')
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', escape: false)
        ->assertDontSee('<script>alert(1)</script>', escape: false)
        ->assertSee(route('profile.edit'))
        ->assertSee(route('security.edit'));
});

test('default seeding does not create accounts', function () {
    $this->seed(DatabaseSeeder::class);
    expect(User::count())->toBe(0);
});

test('development seeding is idempotent and has a random password', function () {
    $this->seed(DevelopmentSeeder::class);
    $user = User::sole();
    $password = $user->password;

    expect(Hash::check('password', $password))->toBeFalse();
    $this->seed(DevelopmentSeeder::class);
    expect(User::count())->toBe(1)->and($user->fresh()->password)->toBe($password);
});

test('development seeding is refused in production', function () {
    app()->instance('env', 'production');

    try {
        (new DevelopmentSeeder)->run();
    } finally {
        expect(User::count())->toBe(0);
    }
})->throws(RuntimeException::class, 'Demo accounts may only be seeded locally or in testing.');
