<?php

use App\Models\User;

test('visitors can open VolleyHub and find registration and login', function () {
    $this->get(route('home'))->assertOk()
        ->assertSee('VolleyHub')
        ->assertSee('Your next game.')
        ->assertSee(route('register'))
        ->assertSee(route('login'));
});

test('signed in players can return to their dashboard from home', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))
        ->assertOk()->assertSee(route('dashboard'))->assertSee('My dashboard');
});
