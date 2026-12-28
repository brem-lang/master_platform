<?php

use App\Jobs\SyncTradingClientJob;
use App\Models\Trading\Client;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('only admins can reach trading routes', function () {
    Queue::fake();
    $client = Client::factory()->create();
    $requests = [
        ['get', route('trading.clients.index')],
        ['get', route('trading.clients.show', $client)],
        ['post', route('trading.clients.refresh', $client)],
    ];

    foreach ($requests as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->create());

    foreach ($requests as [$method, $url]) {
        $this->{$method}($url)->assertForbidden();
    }

    Queue::assertNothingPushed();
});

test('an admin can list and search active clients', function () {
    Client::factory()->create(['full_name' => 'Jane Roe']);
    Client::factory()->create(['full_name' => 'John Smith']);
    Client::factory()->create(['full_name' => 'Jane Gone', 'is_active' => false]);
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('trading.clients.index'))->assertInertia(fn (Assert $page) => $page
        ->component('trading/clients/index')
        ->where('auth.canViewTrading', true)
        ->has('clients.data', 2));

    $this->get(route('trading.clients.index', ['search' => 'jane']))->assertInertia(fn (Assert $page) => $page
        ->has('clients.data', 1)
        ->where('clients.data.0.full_name', 'Jane Roe'));
});

test('an admin can open a client and queue a refresh', function () {
    Queue::fake();
    $client = Client::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('trading.clients.show', $client))->assertInertia(fn (Assert $page) => $page
        ->component('trading/clients/show')
        ->where('client.user_id', $client->user_id));

    $this->post(route('trading.clients.refresh', $client))->assertRedirect();
    Queue::assertPushed(SyncTradingClientJob::class, 1);
});

test('admin access can be granted and revoked, but not mass assigned', function () {
    $user = User::factory()->create();
    $user->fill(['is_admin' => true])->save();
    expect($user->refresh()->is_admin)->toBeFalse();

    $this->artisan('user:admin', ['email' => $user->email])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeTrue();

    $this->artisan('user:admin', ['email' => $user->email, '--revoke' => true])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeFalse();
});

test('public registration is off', function () {
    expect(Route::has('register'))->toBeFalse();
    $this->post('/register')->assertNotFound();
});
