Laravel flow: syncing trading data with queued jobs

cron (every minute) ─► Laravel scheduler
├─ every 10 min ─► SyncTradingClientsJob ─► GET /clients ─► trading_clients
└─ every 30 min ─► trading:dispatch-sync (dispatcher)
└─► SyncTradingClientJob × each client ─► queue "trading"
│
queue workers (Supervisor, 3 processes) ◄┘
└─► /me /wallet /kyc /positions /orders /transactions /support
└─► upsert into your tables
Your pages ─► read your own tables
Refresh button ─► SyncTradingClientJob::dispatch($userId)

---

1. Setup

.env
TRADING_API_URL=https://trading.arqam-capital.com/functions/v1/client-api
TRADING_API_SECRET=b10c5f0670482bfe20578c0901813983bedc00848e6cbd6bfb5ad6c7cae4b437
QUEUE_CONNECTION=database # or redis

config/services.php
'trading' => [
'url' => env('TRADING_API_URL'),
'secret' => env('TRADING_API_SECRET'),
],

Queue table (only needed with QUEUE_CONNECTION=database)
php artisan make:queue-table # Laravel 11+; older versions: php artisan queue:table
php artisan make:queue-failed-table # older versions: php artisan queue:failed-table
php artisan migrate

---

2. Migrations

php artisan make:migration create_trading_tables
public function up(): void
{
Schema::create('trading_clients', function (Blueprint $t) {
$t->uuid('user_id')->primary();
$t->string('client_id')->nullable()->index();
$t->string('full_name')->nullable();
$t->string('email')->nullable()->index();
$t->string('phone')->nullable();
$t->string('country')->nullable();
$t->boolean('is_client')->default(false);
$t->boolean('is_active')->default(true);
$t->string('account_status')->nullable(); // client|demo|active|pending_activation|no_account
$t->string('kyc_status')->nullable(); // not_submitted|pending|approved|rejected
$t->decimal('balance', 18, 2)->default(0);
$t->decimal('equity', 18, 2)->default(0);
$t->decimal('withdrawable', 18, 2)->default(0);
$t->decimal('bonus_total', 18, 2)->default(0);
$t->timestamp('remote_created_at')->nullable();
$t->timestamp('remote_updated_at')->nullable();
$t->timestamp('synced_at')->nullable();
$t->timestamps();
});

    Schema::create('trading_accounts', function (Blueprint $t) {
        $t->uuid('id')->primary();
        $t->uuid('user_id')->index();
        $t->string('account_number')->index();
        $t->string('account_type')->nullable();
        $t->decimal('balance', 18, 2)->default(0);
        $t->decimal('equity', 18, 2)->default(0);
        $t->decimal('margin', 18, 2)->default(0);
        $t->decimal('free_margin', 18, 2)->default(0);
        $t->decimal('bonus_credit', 18, 2)->default(0);
        $t->integer('leverage')->nullable();
        $t->string('currency', 10)->nullable();
        $t->boolean('is_active')->default(true);
        $t->timestamp('remote_created_at')->nullable();
        $t->timestamps();
    });

    Schema::create('trading_positions', function (Blueprint $t) {
        $t->uuid('id')->primary();
        $t->uuid('user_id')->index();
        $t->uuid('account_id')->index();
        $t->string('ticket')->nullable();
        $t->string('symbol')->index();
        $t->string('side', 10);
        $t->decimal('volume', 18, 4);
        $t->decimal('open_price', 18, 6)->nullable();
        $t->decimal('current_price', 18, 6)->nullable();
        $t->decimal('stop_loss', 18, 6)->nullable();
        $t->decimal('take_profit', 18, 6)->nullable();
        $t->decimal('profit', 18, 2)->default(0);
        $t->decimal('commission', 18, 2)->default(0);
        $t->decimal('swap', 18, 2)->default(0);
        $t->decimal('settled_profit', 18, 2)->nullable();
        $t->boolean('is_closed')->default(false)->index();
        $t->timestamp('opened_at')->nullable();
        $t->timestamp('closed_at')->nullable();
        $t->timestamps();
    });

    Schema::create('trading_orders', function (Blueprint $t) {
        $t->uuid('id')->primary();
        $t->uuid('user_id')->index();
        $t->uuid('account_id')->index();
        $t->string('symbol')->index();
        $t->string('order_type', 20);
        $t->string('side', 10);
        $t->decimal('volume', 18, 4);
        $t->decimal('price', 18, 6)->nullable();
        $t->decimal('stop_loss', 18, 6)->nullable();
        $t->decimal('take_profit', 18, 6)->nullable();
        $t->decimal('filled_price', 18, 6)->nullable();
        $t->decimal('filled_volume', 18, 4)->nullable();
        $t->string('status', 20)->index();
        $t->timestamp('expires_at')->nullable();
        $t->timestamp('remote_created_at')->nullable();
        $t->timestamp('remote_updated_at')->nullable();
        $t->timestamps();
    });

    Schema::create('trading_transactions', function (Blueprint $t) {
        $t->uuid('id')->primary();
        $t->uuid('user_id')->index();
        $t->uuid('account_id')->nullable()->index();
        $t->string('type', 30)->index();
        $t->decimal('amount', 18, 2);
        $t->string('currency', 10)->nullable();
        $t->string('status', 20)->index();
        $t->string('payment_method')->nullable();
        $t->string('reference')->nullable();
        $t->timestamp('remote_created_at')->nullable()->index();
        $t->timestamp('processed_at')->nullable();
        $t->timestamps();
    });

    Schema::create('trading_tickets', function (Blueprint $t) {
        $t->uuid('id')->primary();
        $t->uuid('user_id')->index();
        $t->string('ticket_number')->nullable();
        $t->string('subject')->nullable();
        $t->text('description')->nullable();
        $t->string('category')->nullable();
        $t->string('priority')->nullable();
        $t->string('status')->index();
        $t->boolean('unread_for_trader')->default(false);
        $t->timestamp('resolved_at')->nullable();
        $t->timestamp('remote_created_at')->nullable();
        $t->timestamp('remote_updated_at')->nullable();
        $t->timestamps();
    });

    Schema::create('trading_ticket_messages', function (Blueprint $t) {
        $t->uuid('id')->primary();
        $t->uuid('ticket_id')->index();
        $t->string('sender_type', 10);            // user|staff
        $t->string('sender_name')->nullable();
        $t->text('message')->nullable();
        $t->string('attachment_name')->nullable();
        $t->text('attachment_url')->nullable();
        $t->timestamp('remote_created_at')->nullable();
        $t->timestamps();
    });

}

---

3. Models (app/Models/Trading/)

namespace App\Models\Trading;

use Illuminate\Database\Eloquent\Model;

abstract class TradingModel extends Model
{
public $incrementing = false;
protected $keyType = 'string';
protected $guarded = [];
}

class Client extends TradingModel {
protected $table = 'trading_clients';
protected $primaryKey = 'user_id';
public function accounts() { return $this->hasMany(Account::class, 'user_id'); }
public function positions() { return $this->hasMany(Position::class, 'user_id'); }
public function orders() { return $this->hasMany(Order::class, 'user_id'); }
public function transactions() { return $this->hasMany(Transaction::class, 'user_id'); }
public function tickets() { return $this->hasMany(Ticket::class, 'user_id'); }
}

class Account extends TradingModel {
protected $table = 'trading_accounts';
public function client() { return $this->belongsTo(Client::class, 'user_id'); }
public function positions() { return $this->hasMany(Position::class, 'account_id'); }
public function orders() { return $this->hasMany(Order::class, 'account_id'); }
public function transactions() { return $this->hasMany(Transaction::class, 'account_id'); }
}

class Position extends TradingModel {
protected $table = 'trading_positions';
protected $casts = ['is_closed' => 'boolean', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
public function account() { return $this->belongsTo(Account::class, 'account_id'); }
}

class Order extends TradingModel {
protected $table = 'trading_orders';
public function account() { return $this->belongsTo(Account::class, 'account_id'); }
}

class Transaction extends TradingModel {
protected $table = 'trading_transactions';
public function account() { return $this->belongsTo(Account::class, 'account_id'); }
}

class Ticket extends TradingModel {
protected $table = 'trading_tickets';
public function messages() { return $this->hasMany(TicketMessage::class, 'ticket_id')->orderBy('remote_created_at'); }
}

class TicketMessage extends TradingModel {
protected $table = 'trading_ticket_messages';
}
Put each class in its own file; they're shown together here to save space.

---

4. API client (app/Services/Trading/TradingApi.php)

namespace App\Services\Trading;

use Illuminate\Support\Facades\Http;

class TradingApi
{
private function http()
{
return Http::baseUrl(config('services.trading.url'))
->withHeaders(['X-Api-Secret' => config('services.trading.secret')])
->acceptJson()
->timeout(30)
->retry(3, 500, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException
                || optional($e->response ?? null)->serverError());
}

    public function get(string $path, array $query = []): array
    {
        return $this->http()->get($path, $query)->throw()->json();
    }

    /** Every page of a list route. */
    public function all(string $path, array $query = []): array
    {
        $rows = [];
        $page = 1;
        do {
            $res  = $this->get($path, $query + ['page' => $page++, 'limit' => 200]);
            $rows = array_merge($rows, $res['data']);
        } while ($res['meta']['has_more'] ?? false);
        return $rows;
    }

    public function forClient(string $path, string $userId, array $query = []): array
    {
        return $this->get($path, ['user_id' => $userId] + $query)['data'];
    }

}
It retries only on connection errors and 5xx. A 404 client_not_found or a 401 fails straight away, so a bad request isn't retried pointlessly.

---

5. Sync logic (app/Services/Trading/TradingSync.php)

namespace App\Services\Trading;

use App\Models\Trading\{Account, Client, Order, Position, Ticket, TicketMessage, Transaction};
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TradingSync
{
public function \_\_construct(private TradingApi $api) {}

    /** API dates are ISO-8601 with an offset; MySQL wants UTC 'Y-m-d H:i:s'. */
    private function dt(?string $v): ?string
    {
        return $v ? Carbon::parse($v)->utc()->format('Y-m-d H:i:s') : null;
    }

    // ---------- client list ----------
    public function syncClientList(?string $since = null): int
    {
        $rows = $this->api->all('/clients', array_filter(['updated_since' => $since]));

        foreach (array_chunk($rows, 500) as $chunk) {
            Client::upsert(array_map(fn ($c) => [
                'user_id'           => $c['user_id'],
                'client_id'         => $c['client_id'],
                'full_name'         => $c['full_name'],
                'email'             => $c['email'],
                'country'           => $c['country'],
                'is_client'         => $c['is_client'],
                'is_active'         => $c['is_active'] ?? true,
                'remote_created_at' => $this->dt($c['created_at']),
                'remote_updated_at' => $this->dt($c['updated_at']),
            ], $chunk), ['user_id'], ['client_id', 'full_name', 'email', 'country', 'is_client', 'is_active', 'remote_updated_at']);
        }
        return count($rows);
    }

    // ---------- one client ----------
    public function syncClient(string $userId): void
    {
        $me     = $this->api->forClient('/me', $userId);
        $wallet = $this->api->forClient('/wallet', $userId);
        $kyc    = $this->api->forClient('/kyc', $userId);

        $positions = array_merge(
            $this->api->all('/positions', ['user_id' => $userId, 'status' => 'open']),
            $this->api->all('/positions', ['user_id' => $userId, 'status' => 'closed']),
        );
        $orders       = $this->api->all('/orders', ['user_id' => $userId]);
        $transactions = $this->api->all('/transactions', ['user_id' => $userId]);
        $tickets      = $this->api->all('/support', ['user_id' => $userId]);

        // Download everything first, then write it all in one go.
        DB::transaction(function () use ($userId, $me, $wallet, $kyc, $positions, $orders, $transactions, $tickets) {
            Client::updateOrCreate(['user_id' => $userId], [
                'client_id'      => $me['client_id'] ?? null,
                'full_name'      => $me['full_name'] ?? null,
                'email'          => $me['email'] ?? null,
                'phone'          => $me['phone'] ?? null,
                'country'        => $me['country'] ?? null,
                'account_status' => $me['account_status'],
                'kyc_status'     => $kyc['status'],
                'balance'        => $wallet['balance'],
                'equity'         => $wallet['equity'],
                'withdrawable'   => $wallet['withdrawable'],
                'bonus_total'    => $wallet['bonus_total'],
                'synced_at'      => now(),
            ]);

            $this->mirror(Account::class, $userId, $wallet['accounts'], fn ($a) => [
                ...Arr::only($a, ['id', 'account_number', 'account_type', 'balance', 'equity', 'margin',
                                  'free_margin', 'bonus_credit', 'leverage', 'currency', 'is_active']),
                'remote_created_at' => $this->dt($a['created_at']),
            ]);

            $this->mirror(Position::class, $userId, $positions, fn ($p) => [
                ...Arr::only($p, ['id', 'account_id', 'ticket', 'symbol', 'side', 'volume', 'open_price',
                                  'current_price', 'stop_loss', 'take_profit', 'profit', 'commission',
                                  'swap', 'settled_profit', 'is_closed']),
                'opened_at' => $this->dt($p['opened_at']),
                'closed_at' => $this->dt($p['closed_at']),
            ]);

            $this->mirror(Order::class, $userId, $orders, fn ($o) => [
                ...Arr::only($o, ['id', 'account_id', 'symbol', 'order_type', 'side', 'volume', 'price',
                                  'stop_loss', 'take_profit', 'filled_price', 'filled_volume', 'status']),
                'expires_at'        => $this->dt($o['expires_at']),
                'remote_created_at' => $this->dt($o['created_at']),
                'remote_updated_at' => $this->dt($o['updated_at']),
            ]);

            $this->mirror(Transaction::class, $userId, $transactions, fn ($t) => [
                ...Arr::only($t, ['id', 'account_id', 'type', 'amount', 'currency', 'status',
                                  'payment_method', 'reference']),
                'remote_created_at' => $this->dt($t['created_at']),
                'processed_at'      => $this->dt($t['processed_at']),
            ]);

            $this->syncTickets($userId, $tickets);
        });
    }

    /**
     * Upsert this client's rows, then delete local rows the API no longer returns
     * (deleted on the trading side).
     */
    private function mirror(string $model, string $userId, array $rows, callable $map): void
    {
        $data = array_map(fn ($r) => ['user_id' => $userId] + $map($r), $rows);

        foreach (array_chunk($data, 500) as $chunk) {
            $model::upsert($chunk, ['id'], array_keys(Arr::except($chunk[0], ['id'])));
        }
        $model::where('user_id', $userId)->whereNotIn('id', array_column($data, 'id'))->delete();
    }

    private function syncTickets(string $userId, array $tickets): void
    {
        $known = Ticket::where('user_id', $userId)->pluck('remote_updated_at', 'id');

        $this->mirror(Ticket::class, $userId, $tickets, fn ($t) => [
            ...Arr::only($t, ['id', 'ticket_number', 'subject', 'description', 'category', 'priority',
                              'status', 'unread_for_trader']),
            'resolved_at'       => $this->dt($t['resolved_at']),
            'remote_created_at' => $this->dt($t['created_at']),
            'remote_updated_at' => $this->dt($t['updated_at']),
        ]);

        // Only re-download message threads for tickets that are new or changed.
        foreach ($tickets as $t) {
            if (($known[$t['id']] ?? null) === $this->dt($t['updated_at'])) continue;

            $thread = $this->api->forClient("/support/{$t['id']}", $userId);
            TicketMessage::where('ticket_id', $t['id'])->delete();
            $msgs = array_map(fn ($m) => [
                ...Arr::only($m, ['id', 'sender_type', 'sender_name', 'message', 'attachment_name', 'attachment_url']),
                'ticket_id'         => $t['id'],
                'remote_created_at' => $this->dt($m['created_at']),
                'created_at'        => now(),
                'updated_at'        => now(),
            ], $thread['messages']);
            if ($msgs) TicketMessage::insert($msgs);
        }
    }

}

---

6. Jobs

app/Jobs/SyncTradingClientListJob.php (the client list)
namespace App\Jobs;

use App\Services\Trading\TradingSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

class SyncTradingClientListJob implements ShouldQueue, ShouldBeUnique
{
use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(public bool $full = false)
    {
        $this->onQueue('trading');
    }

    public function handle(TradingSync $sync): void
    {
        $startedAt = now()->subMinute()->toIso8601String();   // small overlap so nothing is missed
        $since = $this->full ? null : Cache::get('trading.clients_since');

        $sync->syncClientList($since);
        Cache::forever('trading.clients_since', $startedAt);
    }

}

app/Jobs/SyncTradingClientJob.php (one client's data)
namespace App\Jobs;

use App\Services\Trading\TradingSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use App\Models\Trading\Client;

class SyncTradingClientJob implements ShouldQueue, ShouldBeUnique
{
use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;          // rate-limit releases count as tries
    public array $backoff = [30, 120, 300];
    public int $timeout = 120;
    public int $uniqueFor = 900;

    public function __construct(public string $userId)
    {
        $this->onQueue('trading');
    }

    public function uniqueId(): string
    {
        return $this->userId;
    }

    public function middleware(): array
    {
        return [new RateLimited('trading-api')];
    }

    public function handle(TradingSync $sync): void
    {
        try {
            $sync->syncClient($this->userId);
        } catch (RequestException $e) {
            if ($e->response->status() === 404) {
                // Deleted on the trading side, or became staff: stop syncing them.
                Client::where('user_id', $this->userId)->update(['is_active' => false]);
                return;
            }
            throw $e;   // anything else: retry with backoff
        }
    }

}

---

7. Rate limit (app/Providers/AppServiceProvider.php)

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;

public function boot(): void
{
// About 8 API calls per job, so 60 jobs/min ≈ 8 requests/second to the trading server.
RateLimiter::for('trading-api', fn () => Limit::perMinute(60));
}

---

8. Dispatcher command (app/Console/Commands/DispatchTradingSync.php)

namespace App\Console\Commands;

use App\Jobs\SyncTradingClientJob;
use App\Models\Trading\Client;
use Illuminate\Console\Command;

class DispatchTradingSync extends Command
{
protected $signature = 'trading:dispatch-sync {user_id?}';
protected $description = 'Queue a data sync for one client or for all active clients';

    public function handle(): int
    {
        if ($id = $this->argument('user_id')) {
            SyncTradingClientJob::dispatch($id);
            $this->info("Queued $id");
            return self::SUCCESS;
        }

        $count = 0;
        Client::where('is_active', true)->select('user_id')
            ->chunkById(500, function ($rows) use (&$count) {
                foreach ($rows as $r) { SyncTradingClientJob::dispatch($r->user_id); $count++; }
            }, 'user_id');

        $this->info("Queued $count client syncs");
        return self::SUCCESS;
    }

}

---

9. Scheduler (routes/console.php, Laravel 11+)

use App\Jobs\SyncTradingClientListJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new SyncTradingClientListJob)->everyTenMinutes();
Schedule::command('trading:dispatch-sync')->everyThirtyMinutes()->withoutOverlapping();
Schedule::job(new SyncTradingClientListJob(full: true))->dailyAt('03:00'); // full re-check once a day
On Laravel 10 or older, put the same lines in app/Console/Kernel.php → schedule().

---

10. Server processes

Cron (crontab -e as the web user). This drives the scheduler:

-   -   -   -   - cd /var/www/your-laravel && php artisan schedule:run >> /dev/null 2>&1

Supervisor (/etc/supervisor/conf.d/trading-worker.conf). These are the workers that run the jobs:
[program:trading-worker]
process*name=%(program_name)s*%(process_num)02d
command=php /var/www/your-laravel/artisan queue:work --queue=trading --sleep=3 --max-time=3600
numprocs=3
autostart=true
autorestart=true
user=www-data
stopwaitsecs=150
redirect_stderr=true
stdout_logfile=/var/www/your-laravel/storage/logs/trading-worker.log
supervisorctl reread && supervisorctl update && supervisorctl start "trading-worker:\*"
After each code deploy, run php artisan queue:restart so the workers load the new code.

---

11. Pages and the refresh button

// routes/web.php
use App\Jobs\SyncTradingClientJob;
use App\Models\Trading\Client;

Route::get('/trading/clients', fn () => view('trading.clients', [
'clients' => Client::where('is_active', true)->orderBy('full_name')->paginate(50),
]));

Route::get('/trading/clients/{client}', fn (Client $client) => view('trading.client', [
    'client' => $client->load([
        'accounts',
        'positions' => fn ($q) => $q->orderByDesc('opened_at'),
        'transactions' => fn ($q) => $q->orderByDesc('remote_created_at'),
'tickets.messages',
]),
]));

// Queue a refresh in the background
Route::post('/trading/clients/{userId}/refresh', function (string $userId) {
    SyncTradingClientJob::dispatch($userId);
return back()->with('status', 'Refresh queued — data updates in a few seconds.');
});

// Or refresh right now, while the user waits (about 1–2 seconds)
Route::post('/trading/clients/{userId}/refresh-now', function (string $userId) {
    SyncTradingClientJob::dispatchSync($userId);
return back()->with('status', 'Updated.');
});
Put these routes behind your own Laravel login (->middleware('auth')), because they show every client's data.

---

12. First run, in this order

php artisan migrate
php artisan tinker --execute="App\Jobs\SyncTradingClientListJob::dispatchSync(true);" # pulls about 706 clients
php artisan tinker --execute="echo App\Models\Trading\Client::count();"

php artisan trading:dispatch-sync <one user_id> # test one client first
php artisan queue:work --queue=trading --once # run it; check the tables have data

php artisan trading:dispatch-sync # then queue everyone
After that, start the cron entry and Supervisor, and it runs by itself.
