<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Panels;

use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Panels\PersonRef;
use App\Application\UserRole;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\Query\Builder;

/** Piezas comunes de las consultas de los paneles: búsqueda libre, periodos, paginación estable y personas. */
final class PanelSql
{
    /** Patrón `LIKE` que busca el texto tal cual (escapa `%`, `_` y `\`). La colación no distingue mayúsculas. */
    public static function like(string $q): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
    }

    /**
     * Busca `$q` en cualquiera de esas columnas (sin búsqueda, no filtra).
     *
     * @param  list<string>  $columns
     */
    public static function search(Builder $query, ?string $q, array $columns): void
    {
        if ($q === null || $q === '') {
            return;
        }
        $pattern = self::like($q);
        $query->where(static function (Builder $where) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $where->orWhere($column, 'like', $pattern);
            }
        });
    }

    /** `[inicio, fin)` del periodo sobre la columna. */
    public static function within(Builder $query, string $column, ?DateRange $range): void
    {
        if ($range === null) {
            return;
        }
        $query->where($column, '>=', Sql::dateTime($range->start))->where($column, '<', Sql::dateTime($range->end));
    }

    /**
     * Cuenta las filas que cumplen los filtros de `$base`, y trae la página pedida ordenada por `$orderColumn` y luego por
     * `$idColumn` (desempate estable). `$select` agrega las columnas a la consulta de la página; `$map` convierte cada fila.
     *
     * @template T
     *
     * @param  callable(Builder): void  $select
     * @param  callable(object): T  $map
     * @return Page<T>
     */
    public static function page(
        Builder $base,
        PageRequest $page,
        string $orderColumn,
        bool $descending,
        string $idColumn,
        callable $select,
        callable $map,
    ): Page {
        $total = (clone $base)->count();
        $query = clone $base;
        $select($query);
        $direction = $descending ? 'desc' : 'asc';
        $rows = $query
            ->orderBy($orderColumn, $direction)
            ->orderBy($idColumn, $direction)
            ->offset($page->offset())
            ->limit($page->perPage)
            ->get();

        $items = [];
        foreach ($rows as $row) {
            $items[] = $map($row);
        }

        return new Page($items, $total, $page->page, $page->perPage);
    }

    /** La persona de una fila (`null` si la columna del id viene vacía, p. ej. acciones del sistema). */
    public static function person(mixed $id, mixed $name, mixed $role): ?PersonRef
    {
        if ($id === null || $id === '') {
            return null;
        }

        return new PersonRef((string) $id, (string) $name, UserRole::tryFrom((string) $role) ?? UserRole::Diner);
    }

    public static function stringOrNull(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
