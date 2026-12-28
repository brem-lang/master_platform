<?php

namespace App\Console\Commands;

use App\Jobs\SyncTradingClientJob;
use App\Models\Trading\Client;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Str;

#[Signature('trading:dispatch-sync
    {user_id? : Only sync this client, by the platform\'s user id or the id in our URLs}
    {--only= : Only sync "demo" clients, or "live" for all others}')]
#[Description('Queue a data sync for one client or for all active clients of the active platforms')]
class DispatchTradingSync extends Command
{
    public function handle(): int
    {
        $userId = $this->argument('user_id');
        $only = $this->option('only');

        if ($userId !== null && ! Str::isUuid($userId)) {
            $this->error('The user_id must be a UUID.');

            return self::FAILURE;
        }

        if (! in_array($only, [null, 'demo', 'live'], true)) {
            $this->error('The --only option must be demo or live.');

            return self::FAILURE;
        }

        $count = 0;

        Client::query()
            ->select(['user_id', 'platform_id'])
            ->where('is_active', true)
            ->whereRelation('platform', 'is_active', true)
            ->when($userId !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('remote_id', $userId)
                ->orWhere('user_id', $userId)))
            ->when($only === 'demo', fn (Builder $query) => $query->where('account_status', 'demo'))
            // Clients without a status yet have never been synced, so they count as live.
            ->when($only === 'live', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('account_status')
                ->orWhere('account_status', '!=', 'demo')))
            ->chunkById(500, function ($clients) use (&$count): void {
                foreach ($clients as $client) {
                    SyncTradingClientJob::dispatch($client);
                    $count++;
                }
            }, 'user_id');

        if ($userId !== null && $count === 0) {
            $this->error('No active client has this user_id.');

            return self::FAILURE;
        }

        $this->info("Queued {$count} client syncs");

        return self::SUCCESS;
    }
}
