<?php

namespace App\Http\Controllers\Trading;

use App\Enums\TradingSection;
use App\Http\Controllers\Controller;
use App\Models\Trading\Ticket;
use App\Support\ListFilters;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecordController extends Controller
{
    /**
     * List the synced records of one section, across all clients.
     */
    public function index(Request $request, TradingSection $section): Response
    {
        $query = $section->model()::query()->whereHas('client'); // Leaves out deleted clients.
        $list = ListFilters::apply($request, $query, $section->filterColumns(), $section->dateColumn());
        $search = $list['filters']['search'];

        $records = $query
            ->with(['client:user_id,platform_id,full_name,email', 'client.platform:id,name'])
            ->when($search !== '', function (Builder $query) use ($section, $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn (Builder $query) => $query
                    ->whereAny($section->searchColumns(), 'like', $like)
                    ->orWhereHas('client', fn (Builder $query) => $query
                        ->whereAny(['full_name', 'email', 'client_id'], 'like', $like)));
            })
            ->orderByDesc($section->dateColumn())
            ->orderBy('id')
            ->paginate(ListFilters::perPage($request))
            ->withQueryString();

        return Inertia::render('trading/records/index', [
            'section' => $section->value,
            'records' => $records,
            ...$list,
        ]);
    }

    /**
     * Show one synced record.
     */
    public function show(TradingSection $section, string $id): Response
    {
        $record = $section->model()::query()
            ->with(['client:user_id,platform_id,full_name,email', 'client.platform:id,name'])
            ->whereHas('client')
            ->findOrFail($id);

        if ($record instanceof Ticket) {
            $record->load(['messages' => fn (Builder $query) => $query->orderBy('remote_created_at')]);
        } elseif ($section !== TradingSection::Accounts) {
            $record->load('account:id,account_number');
        }

        return Inertia::render('trading/records/show', [
            'section' => $section->value,
            'record' => $record,
        ]);
    }
}
