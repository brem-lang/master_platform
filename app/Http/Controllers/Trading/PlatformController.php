<?php

namespace App\Http\Controllers\Trading;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trading\PlatformRequest;
use App\Jobs\SyncTradingClientListJob;
use App\Models\Trading\Account;
use App\Models\Trading\Client;
use App\Models\Trading\Order;
use App\Models\Trading\Platform;
use App\Models\Trading\Position;
use App\Models\Trading\Ticket;
use App\Models\Trading\TicketMessage;
use App\Models\Trading\Transaction;
use App\Services\Trading\TradingApi;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlatformController extends Controller
{
    /**
     * List the platforms. The secrets are never sent to the browser.
     */
    public function index(): Response
    {
        $platforms = Platform::query()
            ->with('updatedBy:id,name')
            ->withCount(['clients' => fn ($query) => $query->where('is_active', true)])
            ->withMax('clients', 'synced_at')
            ->orderBy('name')
            ->get()
            ->map(function (Platform $platform): array {
                $syncedAt = $platform->getAttribute('clients_max_synced_at');

                return [
                    'id' => $platform->id,
                    'name' => $platform->name,
                    'url' => $platform->url,
                    'is_active' => $platform->is_active,
                    'clients' => $platform->getAttribute('clients_count'),
                    'last_synced_at' => is_string($syncedAt) ? Date::parse($syncedAt) : null,
                    'updated_by' => $platform->updatedBy?->name,
                    'updated_at' => $platform->updated_at,
                ];
            });

        return Inertia::render('trading/platforms', ['platforms' => $platforms]);
    }

    /**
     * Add a platform and start its first sync.
     */
    public function store(PlatformRequest $request): RedirectResponse
    {
        return $this->save($request, new Platform(['is_active' => true]));
    }

    /**
     * Change a platform. An empty secret keeps the saved one.
     */
    public function update(PlatformRequest $request, Platform $platform): RedirectResponse
    {
        return $this->save($request, $platform);
    }

    /**
     * Pause or resume syncing. The data already synced is kept.
     */
    public function toggle(Request $request, Platform $platform): RedirectResponse
    {
        $active = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $platform->update(['is_active' => $active, 'updated_by' => $request->user()?->id]);

        if ($active) {
            SyncTradingClientListJob::dispatch($platform->id, full: true);
        }

        $this->toast($active ? __('Syncing resumed.') : __('Syncing paused.'));

        return back();
    }

    /**
     * Delete one or more platforms for good, with everything synced from them.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'list', 'max:100'],
            'ids.*' => ['required', 'integer'],
        ])['ids'];

        $deleted = DB::transaction(function () use ($ids): array {
            // Locking the platforms keeps new clients out, and locking the
            // clients waits for syncs that are saving their records.
            $found = Platform::query()->whereKey($ids)->lockForUpdate()->pluck('id')->all();
            Client::withTrashed()->whereIn('platform_id', $found)->lockForUpdate()->pluck('user_id');

            $clients = Client::withTrashed()->whereIn('platform_id', $found)->select('user_id');
            TicketMessage::query()
                ->whereIn('ticket_id', Ticket::query()->whereIn('user_id', $clients)->select('id'))
                ->delete();

            foreach ([Account::class, Position::class, Order::class, Transaction::class, Ticket::class] as $model) {
                $model::query()->whereIn('user_id', $clients)->delete();
            }

            Client::withTrashed()->whereIn('platform_id', $found)->forceDelete();
            Platform::query()->whereKey($found)->delete();

            return $found;
        }, attempts: 3);

        foreach ($deleted as $id) {
            Cache::forget(SyncTradingClientListJob::sinceKey($id));
        }

        Log::info('Trading platforms deleted.', ['platform_ids' => $deleted, 'user_id' => $request->user()?->id]);
        $this->toast(trans_choice('{1} :count platform deleted.|[0,*] :count platforms deleted.', count($deleted)));

        return back();
    }

    /**
     * Save only settings that the platform accepts.
     */
    private function save(PlatformRequest $request, Platform $platform): RedirectResponse
    {
        $settings = $request->validated();

        try {
            $secret = $settings['secret'] ?? (string) $platform->readSecret();
        } catch (DecryptException) {
            throw ValidationException::withMessages(['secret' => __('The saved secret can no longer be read. Enter it again.')]);
        }

        $problem = (new TradingApi($settings['url'], $secret))->problem();

        if ($problem !== null) {
            throw ValidationException::withMessages(['url' => $problem]);
        }

        // Without the secret in the update, an unchanged one is left alone.
        $platform->fill(array_filter($settings, fn (mixed $value): bool => $value !== null));
        $platform->fill(['updated_by' => $request->user()?->id])->save();

        if ($platform->is_active) {
            SyncTradingClientListJob::dispatch($platform->id, full: true, withClients: true);
        }

        $this->toast(__('Platform saved. Its sync is queued.'));

        return back();
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
