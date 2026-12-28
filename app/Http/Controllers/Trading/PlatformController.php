<?php

namespace App\Http\Controllers\Trading;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trading\PlatformRequest;
use App\Jobs\SyncTradingClientListJob;
use App\Models\Trading\Platform;
use App\Services\Trading\TradingApi;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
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
