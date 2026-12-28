<?php

namespace App\Jobs;

use App\Exceptions\Trading\TradingClientNotFound;
use App\Models\Trading\Client;
use App\Services\Trading\TradingSync;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;

class SyncTradingClientJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Waiting for the rate limit is not a failure, so only exceptions count. */
    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    /** Must stay below the queue connection's retry_after. */
    public int $timeout = 180;

    /** Outlives retryUntil(), so a waiting job is never queued twice. */
    public int $uniqueFor = 5 * 3600;

    public string $userId;

    /** For the rate limit, which is separate for each platform. */
    public int $platformId;

    public function __construct(Client $client)
    {
        $this->userId = $client->user_id;
        $this->platformId = $client->platform_id;
        $this->onQueue('trading');
    }

    public function uniqueId(): string
    {
        return $this->userId;
    }

    /**
     * Counted from when the job is queued, so it must leave one worker time to
     * get through every client: about 7 seconds each.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(4);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new RateLimited('trading-api')];
    }

    public function handle(TradingSync $sync): void
    {
        $client = Client::query()->with('platform')->find($this->userId);

        // Deleted here, or its platform was paused, since this was queued.
        if (! $client?->platform->is_active) {
            return;
        }

        try {
            $sync->syncClient($client);
        } catch (TradingClientNotFound) {
            // Deleted on the trading side, or became staff: stop syncing them.
            Client::query()->whereKey($this->userId)->update(['is_active' => false]);
        }
    }
}
