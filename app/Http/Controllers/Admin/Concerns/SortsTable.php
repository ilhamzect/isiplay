<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\Request;

/**
 * Server-side column sorting for paginated admin lists (?sort=key&dir=asc|desc),
 * the counterpart of the client-side <table data-datatable>. Only columns in
 * $columns can be sorted, so the query string never reaches SQL directly.
 * Headers link through the admin.partials.sort-th view.
 */
trait SortsTable
{
    /** @param array<string, string> $columns sort key => database column */
    protected function sortTable(Builder $query, Request $request, array $columns, string $default, string $defaultDir = 'desc'): Builder
    {
        $key = (string) $request->query('sort', '');
        $column = $columns[$key] ?? $columns[$default];
        $dir = $request->query('dir') === 'asc' ? 'asc' : ($request->query('dir') === 'desc' ? 'desc' : $defaultDir);

        // Ties keep a stable order so rows don't jump between pages.
        return $query->orderBy($column, $dir)->orderBy('id', $dir);
    }
}
