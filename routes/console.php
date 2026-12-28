<?php

use App\Jobs\SyncTradingClientListJob;
use App\Models\Trading\Platform;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Each platform gets its own job, so one that is down does not hold up the others.
$queueClientLists = fn (bool $full) => fn () => Platform::query()->where('is_active', true)->pluck('id')
    ->each(fn (int $id) => SyncTradingClientListJob::dispatch($id, $full));

Schedule::call($queueClientLists(false))->name('trading-client-changes')->everyTenMinutes();
Schedule::call($queueClientLists(true))->name('trading-client-lists')->dailyAt('03:05');
Schedule::command('trading:dispatch-sync --only=live')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('trading:dispatch-sync --only=demo')->dailyAt('03:35')->withoutOverlapping();
