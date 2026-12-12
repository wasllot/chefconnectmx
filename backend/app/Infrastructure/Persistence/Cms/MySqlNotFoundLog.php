<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\NotFoundListFilter;
use App\Application\Ports\Cms\NotFoundLog;
use App\Application\Ports\Cms\Paginated;
use App\Domain\Seo\NotFound\NotFoundEntry;
use App\Domain\Seo\NotFound\NotFoundStatus;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/** Registro de 404 (`not_found_log`, una fila por ruta; `path_hash` único). */
final class MySqlNotFoundLog implements NotFoundLog
{
    private const SORTS = ['hits' => 'hits', 'lastSeenAt' => 'last_seen_at', 'path' => 'path'];

    public function __construct(private readonly ConnectionInterface $db) {}

    public function record(string $path, ?Locale $locale, ?string $referrerHost, DateTimeImmutable $now): void
    {
        $at = Sql::dateTime($now);
        // Una sola sentencia atómica: dos 404 simultáneos de la misma ruta suman las dos visitas.
        $this->db->statement(
            'INSERT INTO not_found_log (path_hash, path, locale, referrer_host, hits, first_seen_at, last_seen_at, status, redirect_id)
             VALUES (?, ?, ?, ?, 1, ?, ?, ?, NULL)
             ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen_at = ?, referrer_host = COALESCE(?, referrer_host), locale = COALESCE(locale, ?)',
            [sha1($path), $path, $locale?->value, $referrerHost, $at, $at, NotFoundStatus::Open->value, $at, $referrerHost, $locale?->value],
        );
    }

    public function find(int $id): ?NotFoundEntry
    {
        $row = $this->db->table('not_found_log')->where('id', $id)->first();

        return $row === null ? null : SeoRows::notFound($row);
    }

    public function setStatus(int $id, NotFoundStatus $status, ?string $redirectId): void
    {
        $this->db->table('not_found_log')->where('id', $id)->update(['status' => $status->value, 'redirect_id' => $redirectId]);
    }

    /** @return Paginated<NotFoundEntry> */
    public function list(NotFoundListFilter $filter): Paginated
    {
        $query = $this->db->table('not_found_log');
        if ($filter->status !== null) {
            $query->where('status', $filter->status->value);
        }
        if ($filter->q !== null && trim($filter->q) !== '') {
            $query->where('path', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filter->q)).'%');
        }
        $total = (clone $query)->count();
        $column = self::SORTS[ltrim($filter->sort, '-')] ?? 'hits';
        $rows = $query->orderBy($column, str_starts_with($filter->sort, '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->offset(($filter->page - 1) * $filter->perPage)
            ->limit($filter->perPage)
            ->get()
            ->all();

        return new Paginated(array_values(array_map(static fn (stdClass $row): NotFoundEntry => SeoRows::notFound($row), $rows)), $total);
    }
}
