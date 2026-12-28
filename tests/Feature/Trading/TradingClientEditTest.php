<?php

use App\Enums\TradingSection;
use App\Jobs\SyncTradingClientJob;
use App\Jobs\SyncTradingClientListJob;
use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use App\Models\User;
use App\Services\Trading\TradingSync;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function fakePlatformClient(Client $client): void
{
    Http::preventStrayRequests();
    $me = ['user_id' => $client->remote_id, 'full_name' => 'Platform Name', 'email' => 'platform@example.com'];
    $list = fn (array $data) => Http::response(['data' => $data, 'meta' => ['has_more' => false]]);
    Http::fake([
        '*/clients*' => $list([$me]),
        '*/me*' => $list($me),
        '*/wallet*' => $list(['balance' => 5, 'equity' => 5, 'withdrawable' => 5, 'bonus_total' => 0, 'accounts' => []]),
        '*/kyc*' => $list(['status' => 'approved']),
        '*' => $list([]),
    ]);
}

/** Give a client the id the client list sync will look for. */
function listed(array $attributes): array
{
    $remoteId = fake()->uuid();
    $platform = Platform::query()->first() ?? Platform::factory()->create();

    return [...$attributes, 'remote_id' => $remoteId, 'user_id' => $platform->localId($remoteId)];
}

function details(array $overrides = []): array
{
    return [...['full_name' => 'Old Name', 'email' => 'old@example.com', 'phone' => null, 'country' => null], ...$overrides];
}

test('only admins can edit, delete and restore clients', function () {
    Queue::fake();
    $client = Client::factory()->create(listed(details()));
    $requests = [
        ['patch', route('trading.clients.update', $client)],
        ['delete', route('trading.clients.reset-edits', $client)],
        ['delete', route('trading.clients.destroy', $client)],
        ['delete', route('trading.clients.bulk-destroy', ['ids' => [$client->user_id]])],
        ['post', route('trading.clients.restore', $client)],
    ];

    foreach ($requests as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->create());

    foreach ($requests as [$method, $url]) {
        $this->{$method}($url, details(['full_name' => 'Hacked']))->assertForbidden();
    }

    expect($client->refresh()->full_name)->toBe('Old Name')->and($client->trashed())->toBeFalse();
    Queue::assertNothingPushed();
});

test('edited fields survive both syncs while the others keep updating', function () {
    $client = Client::factory()->create(listed(details()));
    $this->actingAs(User::factory()->admin()->create());

    $this->patch(route('trading.clients.update', $client), details(['full_name' => 'New Name', 'balance' => 999]))
        ->assertSessionHasNoErrors();
    expect($client->refresh()->edits)->toBe(['full_name' => 'New Name'])
        ->and($client->balance)->toBe('0.00');

    fakePlatformClient($client);
    $sync = app(TradingSync::class);

    (new SyncTradingClientListJob($client->platform_id, full: true))->handle($sync);
    expect($client->refresh()->full_name)->toBe('New Name')->and($client->email)->toBe('platform@example.com');

    (new SyncTradingClientJob($client))->handle($sync);
    expect($client->refresh()->full_name)->toBe('New Name')->and($client->balance)->toBe('5.00');

    Queue::fake();
    $this->delete(route('trading.clients.reset-edits', $client))->assertRedirect();
    Queue::assertPushed(SyncTradingClientJob::class, 1);
    (new SyncTradingClientJob($client))->handle($sync);
    expect($client->refresh()->full_name)->toBe('Platform Name')->and($client->edits)->toBeNull();
});

test('invalid details are refused', function () {
    $client = Client::factory()->create(listed(details()));

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('trading.clients.update', $client), details(['email' => 'nope', 'full_name' => str_repeat('a', 256)]))
        ->assertSessionHasErrors(['email', 'full_name']);

    expect($client->refresh()->edits)->toBeNull();
});

test('a deleted client stays hidden through syncs until restored', function () {
    Queue::fake();
    $client = Client::factory()->create(listed(details()));
    $account = $client->accounts()->create(['id' => fake()->uuid(), 'account_number' => '9001']);
    $this->actingAs(User::factory()->admin()->create());
    $listed = fn (int $count, array $query = []) => $this->get(route('trading.clients.index', $query))
        ->assertInertia(fn (Assert $page) => $page->has('clients.data', $count));

    $this->delete(route('trading.clients.destroy', $client))->assertRedirect(route('trading.clients.index'));

    fakePlatformClient($client);
    (new SyncTradingClientListJob($client->platform_id, full: true))->handle(app(TradingSync::class));
    Http::assertSentCount(1);
    (new SyncTradingClientJob($client))->handle(app(TradingSync::class));
    Http::assertSentCount(1);
    $this->artisan('trading:dispatch-sync')->assertSuccessful();
    Queue::assertNothingPushed();

    $listed(0);
    $listed(1, ['deleted' => 1]);
    $this->get(route('trading.clients.show', $client))->assertNotFound();
    $this->get(route('trading.records.show', [TradingSection::Accounts, $account->id]))->assertNotFound();
    $this->get(route('trading.records.index', TradingSection::Accounts))
        ->assertInertia(fn (Assert $page) => $page->has('records.data', 0));

    $this->post(route('trading.clients.restore', $client))->assertRedirect();
    Queue::assertPushed(SyncTradingClientJob::class, 1);
    $listed(1);
    $listed(0, ['deleted' => 1]);
    expect($client->accounts()->count())->toBe(1);
});

test('an admin can delete several clients at once', function () {
    [$first, $second, $kept] = Client::factory()->count(3)->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->delete(route('trading.clients.bulk-destroy', ['search' => 'jane', 'kyc' => 'pending', 'per_page' => '10']), ['ids' => [$first->user_id, $second->user_id]])
        ->assertRedirect(route('trading.clients.index', ['search' => 'jane', 'kyc' => 'pending', 'per_page' => '10']));

    expect(Client::sole()->is($kept))->toBeTrue()
        ->and(Client::onlyTrashed()->count())->toBe(2);
});

test('a bulk delete with a bad selection deletes nothing', function (array $ids) {
    $client = Client::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('trading.clients.bulk-destroy'), ['ids' => $ids ? [$client->user_id, ...$ids] : []])
        ->assertSessionHasErrors();

    expect(Client::count())->toBe(1);
})->with([
    'empty' => [[]],
    'not a uuid' => [['nope']],
    'too many' => [array_fill(0, 100, '11111111-1111-4111-8111-111111111111')],
]);

test('a client deleted while their sync is downloading stays deleted', function () {
    $client = Client::factory()->create(listed(details()));
    fakePlatformClient($client);
    $client->delete();

    app(TradingSync::class)->syncClient($client);

    expect(Client::count())->toBe(0)->and(Client::withTrashed()->sole()->balance)->toBe('5.00');
});
