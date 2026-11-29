<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ServerTableQuery
{
    public static function apply(
        Builder $query,
        Request $request,
        array $searchColumns = [],
        array $sortableColumns = ['id', 'created_at'],
        string $defaultSort = 'id',
        string $defaultDir = 'desc'
    ): LengthAwarePaginator {
        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function (Builder $q) use ($search, $searchColumns) {
                foreach ($searchColumns as $col) {
                    if (str_contains($col, '.')) {
                        [$relation, $relCol] = explode('.', $col, 2);
                        $q->orWhereHas($relation, fn (Builder $rq) => $rq->where($relCol, 'like', "%{$search}%"));
                    } else {
                        $q->orWhere($col, 'like', "%{$search}%");
                    }
                }
            });
        }

        $sortBy = (string) $request->query('sort_by', $defaultSort);
        if (! in_array($sortBy, $sortableColumns, true)) {
            $sortBy = $defaultSort;
        }

        $sortDir = strtolower((string) $request->query('sort_dir', $defaultDir)) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        $requestedPerPage = (int) $request->query('per_page', 10);
        $perPage = $requestedPerPage > 0 ? min(100, $requestedPerPage) : 10;

        return $query->paginate($perPage);
    }
}
