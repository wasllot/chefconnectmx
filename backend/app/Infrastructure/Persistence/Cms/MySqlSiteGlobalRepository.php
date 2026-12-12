<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\SiteGlobalRepository;
use App\Domain\Cms\GlobalKey;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/** Globales del sitio en MySQL (`site_globals`, PK `(global_key, locale)`). */
final class MySqlSiteGlobalRepository implements SiteGlobalRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function lock(GlobalKey $key, Locale $locale): ?SiteGlobal
    {
        $row = $this->db->table('site_globals')->where('global_key', $key->value)->where('locale', $locale->value)->lockForUpdate()->first();

        return $row instanceof stdClass ? CmsRows::global($row) : null;
    }

    public function save(SiteGlobal $global): void
    {
        $this->db->table('site_globals')->updateOrInsert(
            ['global_key' => $global->key->value, 'locale' => $global->locale->value],
            [
                // Siempre un objeto JSON (`{}` si está vacío), nunca `[]`.
                'draft' => Sql::json((object) $global->draft),
                'published' => $global->published === null ? null : Sql::json((object) $global->published),
                'published_at' => Sql::dateTimeOrNull($global->publishedAt),
                'updated_by' => $global->updatedBy,
                'updated_at' => Sql::dateTime($global->updatedAt),
            ],
        );
    }
}
