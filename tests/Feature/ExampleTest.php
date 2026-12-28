<?php

use App\Models\User;

test('guests visiting the default route are sent to login', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('authenticated users visiting the login page are sent to the dashboard', function () {
    $this->actingAs(User::factory()->make())
        ->get(route('login'))
        ->assertRedirect(route('dashboard'));
});
