<?php

use App\Models\Trading\Client;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('only admins receive the trading overview', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('overview', null));

    $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.clients', 0)
            ->where('overview.last_synced_at', null)
            ->has('overview.totals', 0));
});

test('the overview covers active non-demo clients and keeps currencies apart', function () {
    $add = function (array $client, string $currency, int $balance) {
        $client = Client::factory()->create([...$client, 'synced_at' => now()]);
        $account = $client->accounts()->create(['id' => fake()->uuid(), 'account_number' => '1', 'currency' => $currency, 'balance' => $balance, 'equity' => $balance]);
        $client->positions()->create(['id' => fake()->uuid(), 'account_id' => $account->id, 'symbol' => 'EURUSD', 'side' => 'buy', 'volume' => 1, 'is_closed' => false]);
        $client->transactions()->create(['id' => fake()->uuid(), 'type' => 'deposit', 'amount' => $balance, 'status' => 'approved', 'remote_created_at' => now()]);
    };
    $add(['full_name' => 'Jane Roe', 'kyc_status' => 'pending', 'account_status' => 'active'], 'USD', 100);
    $add(['kyc_status' => 'approved'], 'USD', 50);
    $add(['kyc_status' => 'approved'], 'EUR', 30);
    $add(['kyc_status' => 'pending', 'account_status' => 'demo'], 'USD', 9999);
    $add(['kyc_status' => 'pending', 'is_active' => false], 'USD', 9999);

    $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.clients', 3)
            ->where('overview.synced_clients', 3)
            ->where('overview.pending_kyc', 1)
            ->where('overview.open_positions', 3)
            ->has('overview.transactions', 3)
            ->has('overview.totals', 2)
            ->where('overview.totals.0.currency', 'EUR')
            ->where('overview.totals.1.balance', fn ($balance) => (float) $balance === 150.0));
});
