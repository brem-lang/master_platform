<?php

use App\Jobs\SyncTradingClientJob;
use App\Jobs\SyncTradingClientListJob;
use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use App\Services\Trading\TradingSync;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

test('the dispatcher queues only active clients', function () {
    Queue::fake();
    $active = Client::factory()->create();
    Client::factory()->create(['is_active' => false]);

    $this->artisan('trading:dispatch-sync')->assertSuccessful();

    Queue::assertPushedOn('trading', SyncTradingClientJob::class, fn ($job) => $job->userId === $active->user_id);
    Queue::assertPushed(SyncTradingClientJob::class, 1);
});

test('the dispatcher rejects an invalid user id', function () {
    Queue::fake();

    $this->artisan('trading:dispatch-sync', ['user_id' => 'nope'])->assertFailed();

    Queue::assertNothingPushed();
});

test('a client is queued once while a sync is waiting', function () {
    config(['queue.default' => 'database']);
    $client = Client::factory()->create();

    SyncTradingClientJob::dispatch($client);
    SyncTradingClientJob::dispatch($client);

    expect(DB::table('jobs')->count())->toBe(1);
});

test('list syncs of another kind or platform do not block each other', function () {
    config(['queue.default' => 'database']);

    SyncTradingClientListJob::dispatch(1);
    SyncTradingClientListJob::dispatch(1, full: true);
    SyncTradingClientListJob::dispatch(2);
    SyncTradingClientListJob::dispatch(2);

    expect(DB::table('jobs')->count())->toBe(3);
});

test('waiting for the rate limit many times does not fail a job', function () {
    config(['queue.default' => 'database']);
    RateLimiter::for('trading-api', fn () => Limit::perMinute(1));
    $this->mock(TradingSync::class)->shouldReceive('syncClient')->times(8);

    Client::factory()->count(8)->create()->each(fn (Client $client) => SyncTradingClientJob::dispatch($client));

    foreach (range(1, 10) as $i) {
        $this->artisan('queue:work', ['--queue' => 'trading', '--stop-when-empty' => true, '--sleep' => 0]);
        $this->travel(64)->seconds();
    }

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('queue connections wait longer than the slowest job', function () {
    $slowest = max((new SyncTradingClientJob(Client::factory()->create()))->timeout, (new SyncTradingClientListJob(1))->timeout);

    expect(config('queue.connections.database.retry_after'))->toBeGreaterThan($slowest)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan($slowest);
});

test('demo and live clients can be queued apart, and paused platforms are skipped', function () {
    Queue::fake();
    $live = Client::factory()->create(['account_status' => 'active']);
    $new = Client::factory()->create(['account_status' => null]);
    $demo = Client::factory()->create(['account_status' => 'demo']);
    Client::factory()->for(Platform::factory()->state(['is_active' => false]))->create();
    $queued = function (array $arguments): array {
        Queue::fake();
        $this->artisan('trading:dispatch-sync', $arguments)->assertSuccessful();

        return Queue::pushed(SyncTradingClientJob::class)->pluck('userId')->all();
    };

    expect($queued(['--only' => 'live']))->toEqualCanonicalizing([$live->user_id, $new->user_id])
        ->and($queued(['--only' => 'demo']))->toBe([$demo->user_id])
        ->and($queued([]))->toHaveCount(3)
        ->and($queued(['user_id' => $live->remote_id]))->toBe([$live->user_id]);

    $this->artisan('trading:dispatch-sync', ['--only' => 'all'])->assertFailed();
    $this->artisan('trading:dispatch-sync', ['user_id' => fake()->uuid()])->assertFailed();
});

test('a job queued before its platform was paused does nothing', function () {
    $client = Client::factory()->create();
    $client->platform->update(['is_active' => false]);
    $sync = $this->mock(TradingSync::class);
    $sync->shouldNotReceive('syncClient');
    $sync->shouldNotReceive('syncClientList');

    (new SyncTradingClientJob($client))->handle($sync);
    (new SyncTradingClientListJob($client->platform_id))->handle($sync);
});

test('each platform has its own rate limit', function () {
    $clients = [Client::factory()->create(), Client::factory()->for(Platform::factory())->create()];
    $keys = array_map(fn (Client $client) => RateLimiter::limiter('trading-api')(new SyncTradingClientJob($client))->key, $clients);

    expect($keys[0])->not->toBe($keys[1]);
});

test('the schedule queues the client list of every active platform', function () {
    $active = Platform::factory()->count(2)->create();
    Platform::factory()->create(['is_active' => false]);
    Queue::fake();

    foreach (app(Schedule::class)->events() as $event) {
        if ($event->description === 'trading-client-changes') {
            $event->run(app());
        }
    }

    expect(Queue::pushed(SyncTradingClientListJob::class)->pluck('platformId')->all())->toBe($active->modelKeys());
});

test('a first sync also queues the platform\'s clients', function () {
    $client = Client::factory()->create();
    Client::factory()->for(Platform::factory())->create();
    Queue::fake();
    $sync = $this->mock(TradingSync::class);
    $sync->shouldReceive('syncClientList')->once();

    (new SyncTradingClientListJob($client->platform_id, full: true, withClients: true))->handle($sync);

    expect(Queue::pushed(SyncTradingClientJob::class)->pluck('userId')->all())->toBe([$client->user_id]);
});

test('a client at the end of a long queue is still synced', function () {
    config(['queue.default' => 'database']);
    $client = Client::factory()->create();
    $this->mock(TradingSync::class)->shouldReceive('syncClient')->once();

    SyncTradingClientJob::dispatch($client);
    $this->travel(3)->hours();
    SyncTradingClientJob::dispatch($client);
    expect(DB::table('jobs')->count())->toBe(1);

    $this->artisan('queue:work', ['--queue' => 'trading', '--stop-when-empty' => true, '--sleep' => 0]);

    expect(DB::table('failed_jobs')->count())->toBe(0);
});
