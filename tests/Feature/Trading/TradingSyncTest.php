<?php

use App\Exceptions\Trading\UnexpectedTradingResponse;
use App\Jobs\SyncTradingClientJob;
use App\Jobs\SyncTradingClientListJob;
use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use App\Models\Trading\Position;
use App\Models\Trading\Ticket;
use App\Models\Trading\TicketMessage;
use App\Services\Trading\TradingApi;
use App\Services\Trading\TradingSync;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

const USER_ID = '11111111-1111-4111-8111-111111111111';
const ACCOUNT_ID = '22222222-2222-4222-8222-222222222222';
const TICKET_ID = '33333333-3333-4333-8333-333333333333';

function position(string $id, bool $closed = false): array
{
    return ['id' => $id, 'account_id' => ACCOUNT_ID, 'symbol' => 'EURUSD', 'side' => 'buy', 'volume' => 1.5,
        'profit' => 12.34, 'is_closed' => $closed, 'opened_at' => '2026-01-01T10:00:00+04:00', 'closed_at' => null];
}

function ticket(string $updatedAt = '2026-01-02T10:00:00+00:00'): array
{
    return ['id' => TICKET_ID, 'subject' => 'Help', 'status' => 'open', 'updated_at' => $updatedAt];
}

/** Fake the API; each override is the "data" of a route, or a full response. */
function fakeTrading(array $overrides = []): void
{
    $data = $overrides + [
        '/me' => ['client_id' => 'C1', 'full_name' => 'Jane Roe', 'account_status' => 'active'],
        '/wallet' => ['balance' => 100.5, 'equity' => 110, 'withdrawable' => 90, 'bonus_total' => 5,
            'accounts' => [['id' => ACCOUNT_ID, 'account_number' => '9001']]],
        '/kyc' => ['status' => 'approved'],
        '/positions?open' => [position('aaaaaaaa-0000-4000-8000-000000000001')],
        '/positions?closed' => [position('aaaaaaaa-0000-4000-8000-000000000002', closed: true)],
        '/orders' => [],
        '/transactions' => [],
        '/support' => [ticket()],
        '/support/'.TICKET_ID => ['messages' => [
            ['id' => 'bbbbbbbb-0000-4000-8000-000000000001', 'sender_type' => 'user', 'message' => 'Hi', 'attachment_url' => 'javascript:alert(1)'],
        ]],
    ];

    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($data) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $key = str_replace('/api', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $response = $data[isset($query['status']) ? "{$key}?{$query['status']}" : $key];

        return is_array($response) ? Http::response(['data' => $response, 'meta' => ['has_more' => false]]) : $response;
    });
}

function api(string $url = 'https://trading.test/api'): TradingApi
{
    return new TradingApi($url, 'test-secret');
}

/** Sync the test user, who is known from the client list. */
function syncUser(?Platform $platform = null): void
{
    $platform ??= Platform::sole();
    $client = Client::query()->whereBelongsTo($platform)->firstWhere('remote_id', USER_ID)
        ?? Client::factory()->for($platform)->create(['user_id' => $platform->localId(USER_ID), 'remote_id' => USER_ID]);

    app(TradingSync::class)->syncClient($client);
}

function threadRequests(): int
{
    return Http::recorded(fn (Request $r) => str_contains($r->url(), '/support/'))->count();
}

beforeEach(function () {
    Platform::factory()->create(['url' => 'https://trading.test/api']);
    Sleep::fake();
});

test('it stores everything about a client', function () {
    fakeTrading();

    syncUser();

    $client = Client::sole();
    expect($client->full_name)->toBe('Jane Roe')
        ->and($client->balance)->toBe('100.50')
        ->and($client->kyc_status)->toBe('approved')
        ->and($client->synced_at)->not->toBeNull()
        ->and($client->accounts()->count())->toBe(1)
        ->and($client->positions()->count())->toBe(2)
        ->and($client->positions()->first()->opened_at->format('Y-m-d H:i'))->toBe('2026-01-01 06:00')
        ->and(TicketMessage::sole()->message)->toBe('Hi')
        ->and(TicketMessage::sole()->attachment_url)->toBeNull();

    Http::assertSent(fn (Request $r) => $r->hasHeader('X-Api-Secret', 'test-secret'));
});

test('it deletes rows the api no longer returns, only for that client', function () {
    fakeTrading();
    syncUser();
    $other = (new Position)->forceFill([...position('aaaaaaaa-0000-4000-8000-000000000009'), 'user_id' => fake()->uuid(), 'opened_at' => null]);
    $other->save();

    fakeTrading(['/positions?closed' => [], '/support' => []]);
    syncUser();

    expect(Position::orderBy('id')->pluck('id')->all())->toEqualCanonicalizing([Platform::sole()->localId('aaaaaaaa-0000-4000-8000-000000000001'), $other->id])
        ->and(Ticket::count())->toBe(0)
        ->and(TicketMessage::count())->toBe(0);
});

test('a position returned as both open and closed is stored once', function () {
    $id = 'aaaaaaaa-0000-4000-8000-000000000001';
    fakeTrading(['/positions?closed' => [position($id, closed: true)]]);

    syncUser();

    expect(Position::sole()->is_closed)->toBeTrue();
});

test('it only downloads threads of new or changed tickets', function () {
    fakeTrading();
    syncUser();
    expect(threadRequests())->toBe(1);

    fakeTrading();
    syncUser();
    expect(threadRequests())->toBe(0)->and(TicketMessage::count())->toBe(1);

    fakeTrading(['/support' => [ticket('2026-01-03T10:00:00+00:00')]]);
    syncUser();
    expect(threadRequests())->toBe(1)->and(TicketMessage::count())->toBe(1);
});

test('a malformed response leaves local data alone', function () {
    fakeTrading();
    syncUser();

    fakeTrading(['/positions?open' => Http::response(['error' => 'oops'])]);

    expect(fn () => syncUser())->toThrow(UnexpectedTradingResponse::class);
    expect(Position::count())->toBe(2);
});

test('a client missing on the trading side is deactivated', function () {
    $client = Client::factory()->create(['remote_id' => USER_ID]);
    fakeTrading(['/me' => Http::response(['error' => 'client_not_found'], 404)]);

    (new SyncTradingClientJob($client))->handle(app(TradingSync::class));

    expect($client->refresh()->is_active)->toBeFalse();
});

test('any other 404 does not deactivate the client', function () {
    $client = Client::factory()->create(['remote_id' => USER_ID]);
    fakeTrading(['/me' => Http::response('Not Found', 404)]);

    expect(fn () => (new SyncTradingClientJob($client))->handle(app(TradingSync::class)))->toThrow(RequestException::class);
    expect($client->refresh()->is_active)->toBeTrue();
});

test('it follows every page of a list', function () {
    Http::fake(fn (Request $r) => Http::response([
        'data' => [['id' => $r['page']]],
        'meta' => ['has_more' => $r['page'] < 3],
    ]));

    expect(api()->all('/orders'))->toHaveCount(3);
});

test('it refuses a full page without paging info', function () {
    Http::fake(['*' => Http::response(['data' => array_fill(0, 200, ['id' => 'x'])])]);

    expect(fn () => api()->all('/orders'))->toThrow(UnexpectedTradingResponse::class);
});

test('it retries server errors but not client errors', function (int $status, int $requests) {
    Http::fake(['*' => Http::response('', $status)]);

    expect(fn () => api()->all('/orders'))->toThrow(RequestException::class);
    Http::assertSentCount($requests);
})->with([[503, 3], [401, 1]]);

test('it refuses to send the secret over plain http', function () {
    Http::fake();

    expect(fn () => api('http://trading.test/api')->all('/orders'))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
});

test('the client list sync is incremental after the first run, unless full', function () {
    fakeTrading(['/clients' => [['user_id' => USER_ID, 'full_name' => 'Jane Roe']]]);
    $since = fn () => Http::recorded()->last()[0]->data()['updated_since'] ?? null;
    $sync = app(TradingSync::class);

    (new SyncTradingClientListJob(Platform::sole()->id))->handle($sync);
    expect($since())->toBeNull()->and(Client::sole()->full_name)->toBe('Jane Roe');

    (new SyncTradingClientListJob(Platform::sole()->id))->handle($sync);
    expect($since())->not->toBeNull();

    (new SyncTradingClientListJob(Platform::sole()->id, full: true))->handle($sync);
    expect($since())->toBeNull();
});

test('platforms that use the same ids stay separate', function () {
    $first = Platform::sole();
    $second = Platform::factory()->create(['url' => 'https://other.test/api', 'secret' => 'other-secret']);
    $sync = app(TradingSync::class);

    foreach ([[$first, 'Jane First', 100], [$second, 'Jane Second', 200]] as [$platform, $name, $balance]) {
        fakeTrading([
            '/clients' => [['user_id' => USER_ID, 'full_name' => $name]],
            '/me' => ['full_name' => $name],
            '/wallet' => ['balance' => $balance, 'equity' => 0, 'withdrawable' => 0, 'bonus_total' => 0, 'accounts' => [['id' => ACCOUNT_ID, 'account_number' => $name]]],
        ]);
        $sync->syncClientList($platform);
        syncUser($platform);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), $platform->url) && $r->hasHeader('X-Api-Secret', $platform->secret));
        Http::assertNotSent(fn (Request $r) => ! str_starts_with($r->url(), $platform->url));
    }

    expect(Client::orderBy('full_name')->pluck('balance', 'full_name')->all())->toBe(['Jane First' => '100.00', 'Jane Second' => '200.00'])
        ->and(Position::count())->toBe(4)
        ->and(Ticket::count())->toBe(2)
        ->and(TicketMessage::count())->toBe(2);

    foreach (Client::all() as $client) {
        expect($client->accounts()->sole()->account_number)->toBe($client->full_name)
            ->and($client->positions()->first()->account->is($client->accounts()->sole()))->toBeTrue();
    }

    // Rows that disappear from one platform stay on the other.
    fakeTrading(['/positions?open' => [], '/positions?closed' => [], '/support' => []]);
    syncUser($first);
    expect(Position::count())->toBe(2)->and(Ticket::count())->toBe(1);
});
