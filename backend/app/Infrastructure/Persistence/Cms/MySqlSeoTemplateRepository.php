<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\SeoTemplateRepository;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/** Plantillas SEO (`seo_templates`, PK `(entity_type, locale)`). */
final class MySqlSeoTemplateRepository implements SeoTemplateRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    public function find(SeoEntityType $type, Locale $locale): ?SeoTemplateSet
    {
        $row = $this->db->table('seo_templates')->where('entity_type', $type->value)->where('locale', $locale->value)->first();

        return $row === null ? null : SeoRows::template($row);
    }

    /**
     * Todas (tipo × idioma), con la de fábrica donde falte.
     *
     * @return list<SeoTemplateSet>
     */
    public function all(): array
    {
        $stored = [];
        foreach ($this->db->table('seo_templates')->get() as $row) {
            $set = SeoRows::template($row);
            $stored["{$set->entityType->value}:{$set->locale->value}"] = $set;
        }

        return array_map(
            static fn (SeoTemplateSet $fallback): SeoTemplateSet => $stored["{$fallback->entityType->value}:{$fallback->locale->value}"] ?? $fallback,
            SeoTemplateSet::defaults(),
        );
    }

    public function save(SeoTemplateSet $template): void
    {
        $this->db->table('seo_templates')->updateOrInsert(
            ['entity_type' => $template->entityType->value, 'locale' => $template->locale->value],
            [
                'title_tpl' => $template->titleTemplate,
                'description_tpl' => $template->descriptionTemplate,
                'og_title_tpl' => $template->ogTitleTemplate,
                'og_description_tpl' => $template->ogDescriptionTemplate,
                'robots_default' => Sql::json(['index' => $template->robotsIndex, 'follow' => $template->robotsFollow]),
                'schema_type' => $template->schemaType,
                'updated_by' => $template->updatedBy,
                'updated_at' => Sql::dateTime($template->updatedAt ?? $this->clock->now()),
            ],
        );
    }
}
