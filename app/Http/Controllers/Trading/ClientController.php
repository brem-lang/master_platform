<?php

namespace App\Http\Controllers\Trading;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trading\ClientUpdateRequest;
use App\Jobs\SyncTradingClientJob;
use App\Models\Trading\Client;
use App\Support\ListFilters;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    /** Dropdown filters on the client list: name in the URL => column. */
    private const FILTERS = ['status' => 'account_status', 'kyc' => 'kyc_status', 'country' => 'country'];

    /** Most recent rows shown per section on the client page. */
    private const ROWS = 100;

    /**
     * List the active trading clients, or the deleted ones.
     */
    public function index(Request $request): Response
    {
        $deleted = $request->boolean('deleted');
        $query = $deleted ? Client::onlyTrashed() : Client::query()->where('is_active', true);
        $list = ListFilters::apply($request, $query, self::FILTERS, 'remote_created_at');
        $search = $list['filters']['search'];

        $clients = $query
            ->with('platform:id,name')
            ->select(['user_id', 'platform_id', 'client_id', 'full_name', 'email', 'phone', 'country', 'account_status', 'kyc_status', 'balance', 'equity', 'synced_at', 'edits'])
            ->when($search !== '', fn (Builder $query) => $query->whereAny(
                ['full_name', 'email', 'client_id'],
                'like',
                '%'.addcslashes($search, '%_\\').'%',
            ))
            ->orderBy('full_name')
            ->orderBy('user_id')
            ->paginate(ListFilters::perPage($request))
            ->withQueryString();

        return Inertia::render('trading/clients/index', [
            'clients' => $clients,
            'deleted' => $deleted,
            ...$list,
        ]);
    }

    /**
     * Show everything synced for one client.
     */
    public function show(Client $client): Response
    {
        return Inertia::render('trading/clients/show', [
            'client' => $client->load('platform:id,name')->loadCount(['positions', 'orders', 'transactions', 'tickets']),
            'accounts' => $client->accounts()->orderBy('account_number')->get(),
            'positions' => $client->positions()->orderBy('is_closed')->orderByDesc('opened_at')->limit(self::ROWS)->get(),
            'orders' => $client->orders()->orderByDesc('remote_created_at')->limit(self::ROWS)->get(),
            'transactions' => $client->transactions()->orderByDesc('remote_created_at')->limit(self::ROWS)->get(),
            'tickets' => $client->tickets()
                ->with(['messages' => fn (Builder $query) => $query->orderBy('remote_created_at')])
                ->orderByDesc('remote_updated_at')
                ->limit(self::ROWS)
                ->get(),
        ]);
    }

    /**
     * Save edited contact details. The sync keeps them, and nothing is sent to
     * the trading platform.
     */
    public function update(ClientUpdateRequest $request, Client $client): RedirectResponse
    {
        DB::transaction(function () use ($request, $client): void {
            $client = Client::query()->lockForUpdate()->findOrFail($client->user_id);
            $changes = array_filter(
                $request->validated(),
                fn (mixed $value, string $field): bool => $value !== $client->getAttribute($field),
                ARRAY_FILTER_USE_BOTH,
            );

            if ($changes !== []) {
                $client->fill([...$changes, 'edits' => [...$client->edits ?? [], ...$changes]])->save();
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client saved.')]);

        return back();
    }

    /**
     * Drop the edits, and fetch the trading platform's values again.
     */
    public function resetEdits(Client $client): RedirectResponse
    {
        $client->update(['edits' => null]);
        SyncTradingClientJob::dispatch($client);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Edits removed. Platform values return after the next sync.')]);

        return back();
    }

    /**
     * Hide a client and stop syncing them. Their data is kept for a restore.
     */
    public function destroy(Request $request, Client $client): RedirectResponse
    {
        $client->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client deleted.')]);

        return $this->backToList($request);
    }

    /**
     * Delete the selected clients, in the same way as a single one.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // One page is the most that can be selected at once.
            'ids' => ['required', 'array', 'list', 'max:'.max(ListFilters::PER_PAGE)],
            'ids.*' => ['required', 'uuid'],
        ]);

        $count = Client::query()->whereIn('user_id', $data['ids'])->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{1} :count client deleted.|[0,*] :count clients deleted.', $count)]);

        return $this->backToList($request);
    }

    /**
     * Return to the first page of the list, with the filters from the URL. The
     * page the user was on may no longer exist.
     */
    private function backToList(Request $request): RedirectResponse
    {
        return to_route('trading.clients.index', Arr::only(
            $request->query(),
            ['search', 'from', 'to', 'per_page', 'platform', ...array_keys(self::FILTERS)],
        ));
    }

    /**
     * Bring back a deleted client.
     */
    public function restore(Client $client): RedirectResponse
    {
        $client->restore();
        SyncTradingClientJob::dispatch($client);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Client restored.')]);

        return back();
    }

    /**
     * Queue a background refresh of one client.
     */
    public function refresh(Client $client): RedirectResponse
    {
        if (! $client->platform->is_active) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Syncing is paused for this platform.')]);

            return back();
        }

        SyncTradingClientJob::dispatch($client);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refresh queued. Reload the page shortly to see new data.')]);

        return back();
    }
}
