<?php

namespace App\Jobs;

use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use App\Services\Trading\TradingSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class SyncTradingClientListJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 300;

    /** Frees the lock if a worker dies without releasing it. */
    public int $uniqueFor = 1800;

    /**
     * @param  bool  $withClients  also queue every client of the platform afterwards
     */
    public function __construct(public int $platformId, public bool $full = false, public bool $withClients = false)
    {
        $this->onQueue('trading');
    }

    /**
     * Each kind of run locks separately, so none blocks another.
     */
    public function uniqueId(): string
    {
        return $this->platformId.($this->full ? '-full' : '-incremental').($this->withClients ? '-clients' : '');
    }

    /**
     * Where the start of a platform's last list sync is cached.
     */
    public static function sinceKey(int $platformId): string
    {
        return "trading.clients_since.{$platformId}";
    }

    public function handle(TradingSync $sync): void
    {
        $platform = Platform::query()->where('is_active', true)->find($this->platformId);

        if ($platform === null) {
            return;
        }

        $sinceKey = self::sinceKey($platform->id);

        // Overlap by a minute so changes made during the sync are not missed.
        $startedAt = now()->subMinute()->toIso8601String();

        $sync->syncClientList($platform, $this->full ? null : Cache::get($sinceKey));

        Cache::forever($sinceKey, $startedAt);

        if ($this->withClients) {
            $platform->clients()->where('is_active', true)->select(['user_id', 'platform_id'])
                ->eachById(fn (Client $client) => SyncTradingClientJob::dispatch($client), 500, 'user_id');
        }
    }
}
