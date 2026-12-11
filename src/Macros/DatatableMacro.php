<?php

declare(strict_types=1);

namespace Kindharika\ApiStarter\Macros;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Kindharika\ApiStarter\Exceptions\InvalidDatatableColumnException;
use Kindharika\ApiStarter\Support\DatatableColumn;
use Kindharika\ApiStarter\Support\DatatableColumnGuard;

/**
 * Registers Eloquent Builder::datatable() macro for search / filter / sort / date range.
 *
 * Query params (array keys):
 * @phpstan-type DatatableRequest array{
 *     search_key?: string,
 *     search_columns?: string,
 *     sort_column?: string,
 *     sort_type?: string,
 *     filter_columns?: string,
 *     filter_keys?: string,
 *     filter_date_column?: string,
 *     filter_date_start?: string,
 *     filter_date_end?: string,
 *     entries?: int|string
 * }
 *
 * Usage:
 *   $filter = DatatableFilter::fromRequest($request);
 *   Model::query()->datatable($filter->toArray())->paginate($filter->entries);
 *
 * Column names come from the client and are approved by DatatableColumnGuard. Relation methods must
 * declare their return type (e.g. ": BelongsTo") to be searchable or filterable.
 */
class DatatableMacro
{
    /**
     * Bind the datatable macro onto Eloquent Builder.
     *
     * @return void
     */
    public function register(): void
    {
        /**
         * @param  array<string, mixed>  $request
         * @param  bool  $useSort
         * @return Builder
         *
         * @throws InvalidDatatableColumnException
         */
        Builder::macro('datatable', function (array $request = [], bool $useSort = true) {
            /** @var Builder $query */
            $query = $this;

            $searchColumns = blank($request['search_columns'] ?? null) ? [] : explode(',', (string) $request['search_columns']);
            $searchKey = (string) ($request['search_key'] ?? '');
            $defaultSortColumn = config('api-starter.datatable.default_sort_column', 'created_at');
            $sortColumn = (string) ($request['sort_column'] ?? $defaultSortColumn);
            $sortType = $request['sort_type'] ?? config('api-starter.datatable.default_sort_direction', 'desc');
            $filterColumns = blank($request['filter_columns'] ?? null) ? [] : explode(',', (string) $request['filter_columns']);
            $filterKeys = blank($request['filter_keys'] ?? null) ? [] : explode(',', (string) $request['filter_keys']);
            $filterDateColumn = $request['filter_date_column'] ?? null;
            $filterDateStart = $request['filter_date_start'] ?? null;
            $filterDateEnd = $request['filter_date_end'] ?? null;

            // Every name is approved before the first clause is added, so a rejected request leaves the query untouched.
            $guard = new DatatableColumnGuard($query->getModel());

            /** @var list<DatatableColumn> $searches */
            $searches = [];
            foreach ($searchKey === '' ? [] : $searchColumns as $searchColumn) {
                $searchColumn = trim($searchColumn);
                if ($searchColumn !== '') {
                    $searches[] = $guard->searchable($searchColumn);
                }
            }

            /** @var list<array{DatatableColumn, string}> $filters */
            $filters = [];
            foreach ($filterColumns as $i => $filterColumn) {
                $filterColumn = trim($filterColumn);
                if ($filterColumn !== '' && isset($filterKeys[$i])) {
                    $filters[] = [$guard->searchable($filterColumn), $filterKeys[$i]];
                }
            }

            $filtersDate = ! blank($filterDateColumn) && (! blank($filterDateStart) || ! blank($filterDateEnd));
            if ($filtersDate) {
                $filterDateColumn = $guard->sortable((string) $filterDateColumn);
            }

            // The default sort comes from the host's config, not the client: a model hiding created_at must still list.
            if ($useSort && $sortColumn !== $defaultSortColumn) {
                $guard->sortable($sortColumn);
            }

            if ($searches !== []) {
                $operator = DatatableMacro::resolveSearchOperator();
                $pattern = '%' . addcslashes($searchKey, '%_\\') . '%';
                $matches = static fn (Builder $q, string $column): Builder => $q->where($column, $operator, $pattern);

                $query->where(function (Builder $group) use ($searches, $matches): void {
                    foreach ($searches as $search) {
                        $group->orWhere(fn (Builder $q) => $search->constrain($q, $matches));
                    }
                });
            }

            foreach ($filters as [$filter, $filterKey]) {
                $query->where(fn (Builder $group) => $filter->constrain(
                    $group,
                    static fn (Builder $q, string $column): Builder => match (true) {
                        str_contains($filterKey, '|') => $q->whereIn($column, explode('|', $filterKey)),
                        $filterKey === 'null' => $q->whereNull($column),
                        default => $q->where($column, $filterKey),
                    },
                ));
            }

            if ($filtersDate) {
                $query->where(function (Builder $q) use ($filterDateColumn, $filterDateStart, $filterDateEnd): void {
                    if (! blank($filterDateStart)) {
                        $q->where($filterDateColumn, '>=', Carbon::parse($filterDateStart)->toDateTimeString());
                    }
                    if (! blank($filterDateEnd)) {
                        $q->where($filterDateColumn, '<=', Carbon::parse($filterDateEnd)->toDateTimeString());
                    }
                });
            }

            if ($useSort) {
                $query->orderBy($sortColumn, strtolower((string) $sortType) === 'asc' ? 'asc' : 'desc');
            }

            return $query;
        });
    }

    /**
     * Resolve LIKE operator: "ilike" (pgsql) or "like" (mysql/sqlite), or config override.
     *
     * @return 'like'|'ilike'
     */
    public static function resolveSearchOperator(): string
    {
        $configured = config('api-starter.datatable.search_operator', 'auto');

        if ($configured === 'ilike' || $configured === 'like') {
            return $configured;
        }

        $driver = DB::connection()->getDriverName();

        return in_array($driver, ['pgsql'], true) ? 'ilike' : 'like';
    }
}
