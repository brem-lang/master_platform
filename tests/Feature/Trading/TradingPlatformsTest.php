<?php

use App\Jobs\SyncTradingClientListJob;
use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use App\Models\User;
use App\Services\Trading\HostResolver;
use App\Services\Trading\TradingSync;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    $this->actingAs(User::factory()->admin()->create(['name' => 'Ada']))
        ->withSession(['auth.password_confirmed_at' => time()]);
});

function resolvesTo(string ...$addresses): void
{
    test()->mock(HostResolver::class)->shouldReceive('resolve')->andReturn($addresses);
}

function platformAnswers(int $status = 200, array $body = ['data' => []]): void
{
    Http::fake(['*' => Http::response($body, $status)]);
}

function settings(array $overrides = []): array
{
    return [...['name' => 'Alpha', 'url' => 'https://alpha.example.com/api/', 'secret' => 'new-secret'], ...$overrides];
}

test('only admins can manage platforms, and editing one needs a confirmed password', function () {
    $platform = Platform::factory()->create();
    $requests = [
        ['get', route('trading.platforms.index')],
        ['post', route('trading.platforms.store')],
        ['patch', route('trading.platforms.update', $platform)],
        ['patch', route('trading.platforms.toggle', $platform)],
        ['delete', route('trading.platforms.destroy')],
    ];

    $this->withSession(['auth.password_confirmed_at' => 0]);
    $this->patch(route('trading.platforms.update', $platform), settings())->assertRedirect(route('password.confirm'));

    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
    foreach ($requests as [$method, $url]) {
        $this->{$method}($url, ['is_active' => 0])->assertForbidden();
    }

    auth()->logout();
    foreach ($requests as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }

    expect($platform->refresh()->is_active)->toBeTrue();
});

test('a platform is tested, saved with an encrypted secret, and synced', function () {
    resolvesTo('8.8.8.8');
    platformAnswers();

    $this->post(route('trading.platforms.store'), settings())->assertSessionHasNoErrors();

    $platform = Platform::sole();
    expect($platform->url)->toBe('https://alpha.example.com/api')
        ->and($platform->secret)->toBe('new-secret')
        ->and(DB::table('trading_platforms')->value('secret'))->not->toContain('new-secret');
    Http::assertSent(fn (Request $r) => $r->hasHeader('X-Api-Secret', 'new-secret') && str_starts_with($r->url(), 'https://alpha.example.com/api/clients'));
    Queue::assertPushed(fn (SyncTradingClientListJob $job) => $job->platformId === $platform->id && $job->full && $job->withClients);

    Client::factory()->for($platform)->create(['synced_at' => now()]);
    $this->get(route('trading.platforms.index'))
        ->assertDontSee('new-secret')
        ->assertInertia(fn (Assert $page) => $page
            ->component('trading/platforms')
            ->where('platforms.0.clients', 1)
            ->where('platforms.0.updated_by', 'Ada')
            ->missing('platforms.0.secret'));
});

test('a platform can be added and paused without confirming the password', function () {
    resolvesTo('8.8.8.8');
    platformAnswers();
    $this->withSession(['auth.password_confirmed_at' => 0]);

    $this->get(route('trading.platforms.index'))->assertOk();
    $this->post(route('trading.platforms.store'), settings())->assertSessionHasNoErrors();

    $platform = Platform::sole();
    expect($platform->name)->toBe('Alpha');

    $this->from(route('trading.platforms.index'))
        ->patch(route('trading.platforms.toggle', $platform), ['is_active' => 0])
        ->assertRedirect(route('trading.platforms.index'));
    expect($platform->refresh()->is_active)->toBeFalse();
});

test('a platform that fails the test is not saved', function (int $status, array $body, string $message) {
    resolvesTo('8.8.8.8');
    platformAnswers($status, $body);

    $this->post(route('trading.platforms.store'), settings())->assertSessionHasErrors(['url' => $message]);

    expect(Platform::count())->toBe(0);
    Http::assertSentCount(1);
    Queue::assertNothingPushed();
})->with([
    [401, [], 'The platform did not accept the secret.'],
    [500, ['error' => 'internal details'], 'The platform answered with an error (500). Check the address.'],
    [200, ['hello' => 'world'], 'The address answered, but not like a trading platform API.'],
]);

test('unsafe addresses are refused before anything is sent', function (string $url, array $addresses) {
    resolvesTo(...$addresses);
    Http::fake();

    $this->post(route('trading.platforms.store'), settings(['url' => $url]))->assertSessionHasErrors('url');

    Http::assertNothingSent();
    expect(Platform::count())->toBe(0);
})->with([
    'http' => ['http://alpha.example.com', ['8.8.8.8']],
    'login details' => ['https://user:pass@alpha.example.com', ['8.8.8.8']],
    'query' => ['https://alpha.example.com/?a=1', ['8.8.8.8']],
    'loopback' => ['https://alpha.example.com', ['127.0.0.1']],
    'private' => ['https://alpha.example.com', ['8.8.8.8', '10.0.0.5']],
    'cloud metadata' => ['https://alpha.example.com', ['169.254.169.254']],
    'shared' => ['https://alpha.example.com', ['100.64.0.1']],
    'ipv6 loopback' => ['https://alpha.example.com', ['::1']],
    'mapped ipv4' => ['https://alpha.example.com', ['::ffff:127.0.0.1']],
    'ipv6 private' => ['https://alpha.example.com', ['fd00::1']],
    'unknown host' => ['https://alpha.example.com', []],
]);

test('literal addresses are checked as they are', function () {
    expect((new HostResolver)->resolve('[::1]'))->toBe(['::1'])
        ->and((new HostResolver)->resolve('127.0.0.1'))->toBe(['127.0.0.1']);
});

test('an empty secret keeps the saved one, unless the address changes', function () {
    resolvesTo('8.8.8.8');
    platformAnswers();
    $platform = Platform::factory()->create(['url' => 'https://alpha.example.com/api', 'secret' => 'old-secret']);
    $save = fn (array $settings) => $this->patch(route('trading.platforms.update', $platform), settings($settings));

    $save(['name' => 'Renamed', 'secret' => ''])->assertSessionHasNoErrors();
    expect($platform->refresh()->name)->toBe('Renamed')->and($platform->secret)->toBe('old-secret');

    $save(['url' => 'https://evil.example.com', 'secret' => ''])->assertSessionHasErrors('secret');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'evil'));
    expect($platform->refresh()->url)->toBe('https://alpha.example.com/api');

    $save(['secret' => 'newer-secret'])->assertSessionHasNoErrors();
    expect($platform->refresh()->secret)->toBe('newer-secret');
});

test('a secret that can no longer be read can be entered again', function () {
    resolvesTo('8.8.8.8');
    platformAnswers();
    $platform = Platform::factory()->create(['url' => 'https://alpha.example.com/api']);
    DB::table('trading_platforms')->update(['secret' => (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString('lost')]);

    $this->get(route('trading.platforms.index'))->assertOk();
    $this->patch(route('trading.platforms.update', $platform), settings(['secret' => '']))->assertSessionHasErrors('secret');
    $this->patch(route('trading.platforms.update', $platform), settings())->assertSessionHasNoErrors();

    expect($platform->refresh()->secret)->toBe('new-secret');
});

test('names and addresses are unique', function () {
    resolvesTo('8.8.8.8');
    Platform::factory()->create(['name' => 'Alpha', 'url' => 'https://alpha.example.com/api']);

    $this->post(route('trading.platforms.store'), settings())->assertSessionHasErrors(['name', 'url']);
});

test('pausing stops refreshes and keeps data, resuming syncs again', function () {
    $client = Client::factory()->create();
    $toggle = fn (int $active) => $this->patch(route('trading.platforms.toggle', $client->platform_id), ['is_active' => $active])->assertRedirect();

    $toggle(0);
    $this->post(route('trading.clients.refresh', $client))->assertRedirect();
    Queue::assertNothingPushed();
    expect(Client::count())->toBe(1);

    $toggle(1);
    Queue::assertPushed(SyncTradingClientListJob::class, 1);
});

test('platforms are deleted with everything synced from them, and others are kept', function () {
    $clients = Platform::factory()->count(3)->create()->map(fn (Platform $platform) => Client::factory()->for($platform)->create());
    foreach ($clients as $client) {
        $account = $client->accounts()->create(['id' => fake()->uuid(), 'account_number' => 'A1']);
        $shared = ['account_id' => $account->id, 'symbol' => 'EURUSD', 'side' => 'buy', 'volume' => 1];
        $client->positions()->create([...$shared, 'id' => fake()->uuid()]);
        $client->orders()->create([...$shared, 'id' => fake()->uuid(), 'order_type' => 'limit', 'status' => 'pending']);
        $client->transactions()->create(['id' => fake()->uuid(), 'type' => 'deposit', 'amount' => 5, 'status' => 'approved']);
        $client->tickets()->create(['id' => fake()->uuid(), 'status' => 'open'])
            ->messages()->create(['id' => fake()->uuid(), 'sender_type' => 'user']);
    }
    [$first, $second, $kept] = $clients->all();
    $second->delete(); // clients deleted here are still in the table
    Cache::forever(SyncTradingClientListJob::sinceKey($first->platform_id), 'x');

    $this->from(route('trading.platforms.index'))
        ->delete(route('trading.platforms.destroy'), ['ids' => [$first->platform_id, $second->platform_id]])
        ->assertRedirect(route('trading.platforms.index'));

    expect(Platform::pluck('id')->all())->toBe([$kept->platform_id])
        ->and(Client::withTrashed()->pluck('user_id')->all())->toBe([$kept->user_id])
        ->and(Cache::has(SyncTradingClientListJob::sinceKey($first->platform_id)))->toBeFalse();
    foreach (['accounts', 'positions', 'orders', 'transactions', 'tickets'] as $table) {
        expect(DB::table("trading_{$table}")->pluck('user_id')->all())->toBe([$kept->user_id]);
    }
    expect(DB::table('trading_ticket_messages')->pluck('ticket_id')->all())->toBe([$kept->tickets()->sole()->id]);
});

test('deleting platforms needs a valid list of ids', function (array $data) {
    $platform = Platform::factory()->create();

    $this->delete(route('trading.platforms.destroy'), $data)->assertSessionHasErrors();

    expect($platform->exists())->toBeTrue();
})->with([[[]], [['ids' => []]], [['ids' => ['abc']]], [['ids' => 'all']], [['ids' => [[1]]]]]);

test('a sync still running when its platform is deleted leaves nothing behind', function () {
    $client = Client::factory()->create()->load('platform');
    $deleted = false;
    Http::fake(function (Request $request) use ($client, &$deleted) {
        if (! $deleted) {
            $deleted = true;
            $this->delete(route('trading.platforms.destroy'), ['ids' => [$client->platform_id]])->assertRedirect();
        }

        return Http::response(['data' => match (true) {
            str_contains($request->url(), '/wallet') => [
                'balance' => 1, 'equity' => 1, 'withdrawable' => 1, 'bonus_total' => 0,
                'accounts' => [['id' => fake()->uuid(), 'account_number' => 'A1']],
            ],
            default => [],
        }]);
    });

    app(TradingSync::class)->syncClient($client);

    expect($deleted)->toBeTrue()
        ->and(Client::withTrashed()->count())->toBe(0)
        ->and(DB::table('trading_accounts')->count())->toBe(0);
});

test('the platform from the environment is carried over once', function () {
    $migration = require database_path('migrations/2026_12_28_000003_create_trading_platforms_table.php');
    $migration->down();
    config(['services.trading' => ['url' => 'https://old.example.com/api/', 'secret' => 'env-secret']]);

    $migration->up();

    expect(Platform::sole()->only(['name', 'url', 'secret', 'is_active']))->toBe([
        'name' => 'old.example.com', 'url' => 'https://old.example.com/api', 'secret' => 'env-secret', 'is_active' => true,
    ]);
});
