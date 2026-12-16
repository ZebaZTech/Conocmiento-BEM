<?php

namespace App\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

class TareaReporteQuery
{
    public function apply(Builder|Relation $query, array $filters): Builder
    {
        $query = $query instanceof Relation ? $query->getQuery() : $query;

        $order = $filters['orden'] ?? 'created_at';
        $direction = $filters['direccion'] ?? 'desc';

        return $query
            ->when(! empty($filters['estado']), fn (Builder $query) => $query->where('status', $filters['estado']))
            ->when(! empty($filters['categoria_id']), fn (Builder $query) => $query->where('category_id', $filters['categoria_id']))
            ->when(! empty($filters['q']), function (Builder $query) use ($filters) {
                $term = '%'.$filters['q'].'%';

                $query->where(function (Builder $subquery) use ($term) {
                    $subquery->where('title', 'like', $term)
                        ->orWhere('notes', 'like', $term);
                });
            })
            ->when(! empty($filters['desde']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['desde']))
            ->when(! empty($filters['hasta']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['hasta']))
            ->orderBy($order, $direction);
    }
}
