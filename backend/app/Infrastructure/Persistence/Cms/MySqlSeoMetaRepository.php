<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Shared\Locale;
use Illuminate\Database\ConnectionInterface;

/** Metadatos SEO (`seo_meta`, PK `(entity_type, entity_id, locale)`). */
final class MySqlSeoMetaRepository implements SeoMetaRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    public function find(SeoEntityType $type, string $entityId, Locale $locale): ?SeoMeta
    {
        $row = $this->db->table('seo_meta')
            ->where('entity_type', $type->value)
            ->where('entity_id', $entityId)
            ->where('locale', $locale->value)
            ->first();

        return $row === null ? null : SeoRows::meta($row);
    }

    public function allOfTypes(array $types): array
    {
        if ($types === []) {
            return [];
        }
        $metas = [];
        foreach ($this->db->table('seo_meta')
            ->whereIn('entity_type', array_map(static fn (SeoEntityType $type): string => $type->value, $types))
            ->orderBy('entity_type')
            ->orderBy('entity_id')
            ->orderBy('locale')
            ->get() as $row) {
            $metas[] = SeoRows::meta($row);
        }

        return $metas;
    }

    public function save(SeoMeta $meta): void
    {
        $this->db->table('seo_meta')->updateOrInsert(
            ['entity_type' => $meta->entityType->value, 'entity_id' => $meta->entityId, 'locale' => $meta->locale->value],
            SeoRows::metaColumns($meta, $this->clock->now()),
        );
    }

    public function keyphraseUsers(Locale $locale, string $normalizedKeyphrase, ?SeoEntityType $excludeType, ?string $excludeId): array
    {
        $users = [];
        foreach ($this->db->table('seo_meta')
            ->select(['entity_type', 'entity_id'])
            ->where('locale', $locale->value)
            ->where('focus_keyphrase_norm', $normalizedKeyphrase)
            ->orderBy('entity_type')
            ->get() as $row) {
            $type = SeoEntityType::from((string) $row->entity_type);
            $id = (string) $row->entity_id;
            if ($type !== $excludeType || $id !== $excludeId) {
                $users[] = ['entityType' => $type, 'entityId' => $id];
            }
        }

        return $users;
    }
}
