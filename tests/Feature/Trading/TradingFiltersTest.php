<?php

use App\Enums\TradingSection;
use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->actingAs(User::factory()->admin()->create()));

test('clients can be filtered, alone and combined', function () {
    Client::factory()->create(['full_name' => 'Jane', 'account_status' => 'demo', 'kyc_status' => 'pending', 'country' => 'AE', 'remote_created_at' => '2026-01-10 23:59:59']);
    Client::factory()->create(['full_name' => 'John', 'account_status' => 'client', 'kyc_status' => 'pending', 'country' => 'PH', 'remote_created_at' => '2026-01-11 00:00:00']);
    Client::factory()->create(['full_name' => 'Gone', 'country' => 'US', 'is_active' => false]);
    $names = fn (array $query) => collect($this->get(route('trading.clients.index', $query))->assertOk()->inertiaProps('clients.data'))->pluck('full_name')->all();

    expect($names([]))->toBe(['Jane', 'John'])
        ->and($names(['status' => 'demo']))->toBe(['Jane'])
        ->and($names(['kyc' => 'pending']))->toBe(['Jane', 'John'])
        ->and($names(['kyc' => 'pending', 'country' => 'PH']))->toBe(['John'])
        ->and($names(['country' => 'PH', 'search' => 'jane']))->toBe([])
        ->and($names(['to' => '2026-01-10']))->toBe(['Jane'])
        ->and($names(['from' => '2026-01-11']))->toBe(['John'])
        ->and($names(['from' => '2026-01-10', 'to' => '2026-01-11']))->toBe(['Jane', 'John']);

    // Only values in the list are offered, and choosing one keeps the others.
    $this->get(route('trading.clients.index', ['country' => 'PH']))->assertInertia(fn (Assert $page) => $page
        ->where('options.country', ['AE', 'PH'])
        ->where('filters.country', 'PH'));
});

test('every section can be filtered by each of its dropdowns and by date', function (TradingSection $section, array $match, array $other) {
    $client = Client::factory()->create();
    $account = ['account_id' => fake()->uuid()];
    $base = match ($section) {
        TradingSection::Accounts => ['account_number' => '1'],
        TradingSection::Positions => [...$account, 'volume' => 1],
        TradingSection::Orders => [...$account, 'volume' => 1],
        TradingSection::Transactions => ['amount' => 1],
        TradingSection::Tickets => [],
    };
    $ids = [fake()->uuid(), fake()->uuid()];

    foreach ([$match, $other] as $i => $values) {
        $section->model()::query()->create([
            ...$base, ...$values, 'id' => $ids[$i], 'user_id' => $client->user_id,
            $section->dateColumn() => $i === 0 ? '2026-01-10 12:00:00' : '2026-02-10 12:00:00',
        ]);
    }

    $found = fn (array $query) => collect($this->get(route('trading.records.index', [$section, ...$query]))->assertOk()->inertiaProps('records.data'))->pluck('id')->all();
    $names = array_keys($section->filterColumns());
    expect($found([]))->toHaveCount(2);

    foreach (array_values($match) as $i => $value) {
        $value = is_bool($value) ? ($section === TradingSection::Accounts ? 'active' : 'closed') : $value;
        expect($found([$names[$i] => $value]))->toBe([$ids[0]]);
    }

    expect($found(['from' => '2026-01-10', 'to' => '2026-01-10']))->toBe([$ids[0]]);
})->with([
    [TradingSection::Accounts, ['is_active' => true, 'account_type' => 'vip', 'currency' => 'USD'], ['is_active' => false, 'account_type' => 'standard', 'currency' => 'EUR']],
    [TradingSection::Positions, ['is_closed' => true, 'symbol' => 'EURUSD', 'side' => 'buy'], ['is_closed' => false, 'symbol' => 'XAUUSD', 'side' => 'sell']],
    [TradingSection::Orders, ['status' => 'pending', 'symbol' => 'EURUSD', 'order_type' => 'limit', 'side' => 'buy'], ['status' => 'filled', 'symbol' => 'XAUUSD', 'order_type' => 'stop', 'side' => 'sell']],
    [TradingSection::Transactions, ['status' => 'approved', 'type' => 'deposit', 'currency' => 'USD', 'payment_method' => 'card'], ['status' => 'pending', 'type' => 'withdrawal', 'currency' => 'EUR', 'payment_method' => 'bank']],
    [TradingSection::Tickets, ['status' => 'open', 'priority' => 'high', 'category' => 'billing'], ['status' => 'closed', 'priority' => 'low', 'category' => 'other']],
]);

test('malformed filters are refused and unknown values are ignored', function () {
    Client::factory()->create(['country' => 'AE']);

    $this->get(route('trading.clients.index', ['from' => 'yesterday', 'country' => ['AE']]))
        ->assertSessionHasErrors(['from', 'country']);

    $this->get(route('trading.clients.index', ['country' => "AE' or 1=1"]))->assertInertia(fn (Assert $page) => $page
        ->has('clients.data', 1)
        ->where('filters.country', ''));
});

test('the rows per page can be chosen on every list, and page links keep it', function () {
    $clients = Client::factory()->count(12)->create();
    $clients->each(fn (Client $client) => $client->accounts()->create(['id' => fake()->uuid(), 'account_number' => '1']));

    foreach ([['trading.clients.index', [], 'clients'], ['trading.records.index', [TradingSection::Accounts], 'records']] as [$route, $parameters, $prop]) {
        $this->get(route($route, $parameters))->assertInertia(fn (Assert $page) => $page
            ->has("{$prop}.data", 12)
            ->where("{$prop}.per_page", 50));

        $this->get(route($route, [...$parameters, 'per_page' => 10]))->assertInertia(fn (Assert $page) => $page
            ->has("{$prop}.data", 10)
            ->where("{$prop}.next_page_url", fn (string $url) => str_contains($url, 'per_page=10')));

        $this->get(route($route, [...$parameters, 'per_page' => 100000]))->assertSessionHasErrors('per_page');
    }
});

test('every list and the dashboard can show one platform', function () {
    $first = Client::factory()->for(Platform::factory()->state(['name' => 'Alpha']))->create();
    $second = Client::factory()->for(Platform::factory()->state(['name' => 'Beta']))->create();

    foreach ([$first, $second] as $client) {
        $client->accounts()->create(['id' => fake()->uuid(), 'account_number' => '1']);
    }

    $this->get(route('trading.clients.index', ['platform' => 'Beta']))->assertInertia(fn (Assert $page) => $page
        ->where('options.platform', ['Alpha', 'Beta'])
        ->has('clients.data', 1)
        ->where('clients.data.0.platform.name', 'Beta'));

    $this->get(route('trading.records.index', [TradingSection::Accounts, 'platform' => 'Beta']))->assertInertia(fn (Assert $page) => $page
        ->has('records.data', 1)
        ->where('records.data.0.client.platform.name', 'Beta'));

    $this->get(route('dashboard', ['platform' => 'Beta']))->assertInertia(fn (Assert $page) => $page
        ->where('overview.platform', 'Beta')
        ->where('overview.clients', 1));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('overview.clients', 2));
});
