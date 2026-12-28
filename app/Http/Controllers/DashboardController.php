<?php

namespace App\Http\Controllers;

use App\Models\Trading\Account;
use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use App\Models\Trading\Position;
use App\Models\Trading\Transaction;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the dashboard, with the trading overview for users allowed to see it.
     */
    public function __invoke(Request $request): Response
    {
        if (! $request->user()?->can('viewTrading')) {
            return Inertia::render('dashboard', ['overview' => null]);
        }

        $platforms = Platform::query()->orderBy('name')->get(['id', 'name']);
        $platform = $platforms->firstWhere('name', $request->string('platform')->toString());

        return Inertia::render('dashboard', [
            'overview' => [
                ...$this->overview($platform),
                'platform' => $platform->name ?? '',
                'platforms' => $platforms->pluck('name'),
            ],
        ]);
    }

    /**
     * Figures cover active clients, without the ones marked as demo, of one
     * platform or of all of them.
     *
     * @return array<string, mixed>
     */
    private function overview(?Platform $platform): array
    {
        $ofPlatform = fn () => Client::query()->when($platform, fn (Builder $query) => $query->where('platform_id', $platform?->id));
        $clients = fn () => $ofPlatform()->where($this->liveClients(...));

        return [
            'clients' => $clients()->count(),
            'synced_clients' => $clients()->whereNotNull('synced_at')->count(),
            'pending_kyc' => $clients()->where('kyc_status', 'pending')->count(),
            'open_positions' => Position::query()
                ->where('is_closed', false)
                ->whereIn('user_id', $clients()->select('user_id'))
                ->count(),
            'last_synced_at' => $ofPlatform()->orderByDesc('synced_at')->first(['user_id', 'synced_at'])?->synced_at,
            // Per currency, because amounts in different currencies cannot be added.
            'totals' => Account::query()
                ->toBase()
                ->select('currency')
                ->selectRaw('count(*) as accounts, sum(balance) as balance, sum(equity) as equity')
                ->where('is_active', true)
                ->whereIn('user_id', $clients()->select('user_id'))
                ->groupBy('currency')
                ->orderBy('currency')
                ->get(),
            'transactions' => Transaction::query()
                ->select(['id', 'user_id', 'type', 'amount', 'currency', 'status', 'remote_created_at'])
                ->with(['client:user_id,platform_id,full_name,email', 'client.platform:id,name'])
                ->whereIn('user_id', $clients()->select('user_id'))
                ->orderByDesc('remote_created_at')
                ->limit(10)
                ->get(),
        ];
    }

    private function liveClients(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->whereNull('account_status')
                ->orWhere('account_status', '!=', 'demo'));
    }
}
