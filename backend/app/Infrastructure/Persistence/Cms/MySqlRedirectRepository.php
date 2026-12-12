<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\Paginated;
use App\Application\Ports\Cms\RedirectListFilter;
use App\Application\Ports\Cms\RedirectRepository;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Redirecciones (`redirects`). El índice único es `(match_type, source_hash)`. */
final class MySqlRedirectRepository implements RedirectRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function find(string $id): ?RedirectRule
    {
        $row = $this->db->table('redirects')->where('id', $id)->first();

        return $row === null ? null : SeoRows::redirect($row);
    }

    public function findBySource(RedirectMatchType $type, string $source): ?RedirectRule
    {
        $row = $this->db->table('redirects')->where('match_type', $type->value)->where('source_hash', sha1($source))->first();

        return $row === null ? null : SeoRows::redirect($row);
    }

    public function insert(RedirectRule $rule): void
    {
        $this->db->table('redirects')->insert(SeoRows::redirectColumns($rule));
    }

    public function update(RedirectRule $rule): void
    {
        $columns = SeoRows::redirectColumns($rule);
        unset($columns['id'], $columns['created_at'], $columns['created_by'], $columns['hits'], $columns['last_hit_at'], $columns['origin']);
        $this->db->table('redirects')->where('id', $rule->id)->update($columns);
    }

    public function delete(string $id): void
    {
        $this->db->table('redirects')->where('id', $id)->delete();
    }

    public function active(): array
    {
        return $this->map($this->db->table('redirects')
            ->where('is_active', true)
            ->orderByRaw("CASE match_type WHEN 'exact' THEN 0 WHEN 'prefix' THEN 1 ELSE 2 END")
            ->orderByRaw('CHAR_LENGTH(source_path) DESC')
            ->orderBy('created_at')
            ->get()
            ->all());
    }

    public function retarget(string $oldTarget, string $newTarget, DateTimeImmutable $now): int
    {
        return $this->db->table('redirects')
            ->where('target', $oldTarget)
            ->update(['target' => $newTarget, 'updated_at' => Sql::dateTime($now)]);
    }

    public function deleteExactSource(string $source): int
    {
        return $this->db->table('redirects')
            ->where('match_type', RedirectMatchType::Exact->value)
            ->where('source_hash', sha1($source))
            ->delete();
    }

    /** @return Paginated<RedirectRule> */
    public function list(RedirectListFilter $filter): Paginated
    {
        $query = $this->db->table('redirects');
        if ($filter->q !== null && trim($filter->q) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filter->q)).'%';
            $query->where(static fn (Builder $q) => $q->where('source_path', 'like', $like)->orWhere('target', 'like', $like));
        }
        if ($filter->origin !== null) {
            $query->where('origin', $filter->origin->value);
        }
        if ($filter->active !== null) {
            $query->where('is_active', $filter->active);
        }
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('created_at')->orderBy('id')
            ->offset(($filter->page - 1) * $filter->perPage)
            ->limit($filter->perPage)
            ->get()
            ->all();

        return new Paginated($this->map($rows), $total);
    }

    /** @return list<RedirectRule> */
    public function all(): array
    {
        return $this->map($this->db->table('redirects')->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<RedirectRule>
     */
    private function map(array $rows): array
    {
        return array_values(array_map(static fn (stdClass $row): RedirectRule => SeoRows::redirect($row), $rows));
    }
}
