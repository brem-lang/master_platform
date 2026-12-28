<?php

use App\Enums\TradingSection;
use App\Models\Trading\Client;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function clientWithRecords(string $name): Client
{
    $client = Client::factory()->create(['full_name' => $name]);
    $account = $client->accounts()->create(['id' => fake()->uuid(), 'account_number' => "{$name}-1", 'is_active' => true]);
    $shared = ['account_id' => $account->id, 'symbol' => 'EURUSD', 'side' => 'buy', 'volume' => 1];
    $client->positions()->create([...$shared, 'id' => fake()->uuid(), 'is_closed' => false]);
    $client->orders()->create([...$shared, 'id' => fake()->uuid(), 'order_type' => 'limit', 'status' => 'pending']);
    $client->transactions()->create(['id' => fake()->uuid(), 'account_id' => $account->id, 'type' => 'deposit', 'amount' => 5, 'status' => 'approved']);
    $ticket = $client->tickets()->create(['id' => fake()->uuid(), 'subject' => 'Help', 'status' => 'open']);
    $ticket->messages()->create(['id' => fake()->uuid(), 'sender_type' => 'user', 'message' => 'Hi']);

    return $client;
}

test('an admin can list, search, filter and view every section', function (TradingSection $section, string $match, string $other) {
    $client = clientWithRecords('Jane');
    clientWithRecords('John');
    $record = $section->model()::query()->where('user_id', $client->user_id)->sole();
    $this->actingAs(User::factory()->admin()->create());
    $list = fn (array $query, int $count) => $this->get(route('trading.records.index', [$section, ...$query]))
        ->assertInertia(fn (Assert $page) => $page->component('trading/records/index')->has('records.data', $count));

    $list([], 2);
    $list(['search' => 'jane'], 1);
    $list(['status' => $match], 2);
    $list(['status' => $match, 'search' => 'jane'], 1);

    if ($other !== '') {
        $list(['status' => $other], 0);
    }

    $this->get(route('trading.records.show', [$section, $record->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('trading/records/show')
            ->where('record.id', $record->id)
            ->where('record.client.full_name', 'Jane'));
})->with([
    [TradingSection::Accounts, 'active', 'inactive'],
    [TradingSection::Positions, 'open', 'closed'],
    [TradingSection::Orders, 'pending', ''],
    [TradingSection::Transactions, 'approved', ''],
    [TradingSection::Tickets, 'open', ''],
]);

test('a ticket page includes its messages', function () {
    $ticket = clientWithRecords('Jane')->tickets()->sole();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('trading.records.show', [TradingSection::Tickets, $ticket->id]))
        ->assertInertia(fn (Assert $page) => $page->where('record.messages.0.message', 'Hi'));
});

test('only admins can reach the record pages', function () {
    $account = clientWithRecords('Jane')->accounts()->sole();
    $urls = [
        route('trading.records.index', TradingSection::Accounts),
        route('trading.records.show', [TradingSection::Accounts, $account->id]),
    ];

    foreach ($urls as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->create());

    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
});

test('unknown sections and records are not found', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/trading/users')->assertNotFound();
    $this->get(route('trading.records.show', [TradingSection::Orders, fake()->uuid()]))->assertNotFound();
});
