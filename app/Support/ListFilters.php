<?php

namespace App\Support;

use App\Models\Trading\Client;
use App\Models\Trading\Platform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;

/**
 * The dropdown and date filters shared by the trading list pages.
 */
class ListFilters
{
    /** Rows per page on offer. Keep in step with pagination.tsx. */
    public const PER_PAGE = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 50;

    /** Boolean columns, with the names their values get in the URL. */
    private const BOOLEANS = [
        'is_active' => ['active' => true, 'inactive' => false],
        'is_closed' => ['open' => false, 'closed' => true],
    ];

    /**
     * Narrow the query to the filters in the request. Call it before adding a
     * search, so the dropdowns offer every value the list can hold.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string>  $columns  trusted column names, keyed by filter name
     * @return array{filters: array<string, string>, options: array<string, list<string>>}
     */
    public static function apply(Request $request, Builder $query, array $columns, string $dateColumn): array
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', Rule::in(self::PER_PAGE)],
            ...array_fill_keys(['platform', ...array_keys($columns)], ['nullable', 'string', 'max:255']),
        ]);

        $filters = ['search' => trim((string) ($input['search'] ?? ''))];

        // Names are unique, so they can stand for the platform in the URL.
        $platforms = Platform::query()->orderBy('name')->pluck('id', 'name')->all();
        $options = ['platform' => array_map(strval(...), array_keys($platforms))];
        $platform = (string) ($input['platform'] ?? '');
        $filters['platform'] = array_key_exists($platform, $platforms) ? $platform : '';

        if ($filters['platform'] !== '') {
            $query->getModel() instanceof Client
                ? $query->where('platform_id', $platforms[$platform])
                : $query->whereRelation('client', 'platform_id', $platforms[$platform]);
        }

        $base = clone $query;

        foreach ($columns as $name => $column) {
            $values = self::BOOLEANS[$column] ?? self::storedValues($base, $column);
            $options[$name] = array_map(strval(...), array_keys($values));

            // Anything that is not on offer is ignored.
            $value = (string) ($input[$name] ?? '');
            $filters[$name] = array_key_exists($value, $values) ? $value : '';

            if ($filters[$name] !== '') {
                $query->where($column, $values[$value]);
            }
        }

        $filters['from'] = (string) ($input['from'] ?? '');
        $filters['to'] = (string) ($input['to'] ?? '');

        if ($filters['from'] !== '') {
            $query->where($dateColumn, '>=', $filters['from'].' 00:00:00');
        }

        if ($filters['to'] !== '') {
            $query->where($dateColumn, '<', Date::parse($filters['to'])->addDay()->format('Y-m-d H:i:s'));
        }

        return ['filters' => $filters, 'options' => $options];
    }

    /**
     * The chosen rows per page, already validated by apply().
     */
    public static function perPage(Request $request): int
    {
        return $request->integer('per_page') ?: self::DEFAULT_PER_PAGE;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $base
     * @return array<array-key, string>
     */
    private static function storedValues(Builder $base, string $column): array
    {
        $values = [];

        foreach ((clone $base)->toBase()->distinct()->orderBy($column)->pluck($column) as $value) {
            if (is_string($value) && $value !== '') {
                $values[$value] = $value;
            }
        }

        return $values;
    }
}
