<?php

declare(strict_types=1);

namespace App\Infrastructure\Seo;

use App\Application\Ports\Cms\IndexedSeoEntity;
use App\Application\Ports\Cms\SeoEntity;
use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Application\ReadModels\AllyProfileView;
use App\Application\ReadModels\CatalogReader;
use App\Application\ReadModels\ZoneSummary;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Cms\PageStatus;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Container\Attributes\Config;
use Illuminate\Database\ConnectionInterface;

/**
 * Entidades del catálogo vistas desde el SEO. Los datos públicos del aliado y las zonas salen del `CatalogReader` (solo aliados
 * aprobados y publicados); las ocasiones, de `config/cms.php` (la misma lista que `src/lib/occasions.ts` del front). Para buscar
 * por id o por nombre se leen `ally_profiles`, `zones` y `pages` en modo solo lectura.
 */
final class CatalogSeoEntityDirectory implements SeoEntityDirectory
{
    /** Id del listado general de aliados (`/allies`). */
    public const LISTING_ID = 'allies';

    private const ALLY_TYPE_LABELS = [
        'es' => ['chef' => 'chef', 'mixologist' => 'mixólogo', 'sommelier' => 'sommelier'],
        'en' => ['chef' => 'chef', 'mixologist' => 'mixologist', 'sommelier' => 'sommelier'],
    ];

    /** @param  array<string, array{es?: string, en?: string}>  $occasions */
    public function __construct(
        private readonly CatalogReader $catalog,
        private readonly ConnectionInterface $db,
        #[Config('cms.occasions')]
        private readonly array $occasions = [],
    ) {}

    public function find(SeoEntityType $type, string $slug, Locale $locale, ?string $allyType = null): ?SeoEntity
    {
        return match ($type) {
            SeoEntityType::Ally => $this->ally($slug, $locale, $allyType),
            SeoEntityType::Zone => $this->zone($slug),
            SeoEntityType::Occasion => $this->occasion($slug, $locale),
            SeoEntityType::Listing => $slug === self::LISTING_ID ? $this->listing($locale) : null,
            SeoEntityType::Page => null,
        };
    }

    public function label(SeoEntityType $type, string $id, Locale $locale): ?string
    {
        $label = match ($type) {
            SeoEntityType::Page => $this->db->table('pages')->where('id', $id)->where('status', '<>', PageStatus::Archived->value)->value('title'),
            SeoEntityType::Ally => $this->db->table('ally_profiles')->where('id', $id)->value('display_name'),
            SeoEntityType::Zone => $this->db->table('zones')->where('id', $id)->value('name'),
            SeoEntityType::Occasion => $this->occasionName($id, $locale),
            SeoEntityType::Listing => $id === self::LISTING_ID ? $this->listing($locale)->label : null,
        };

        return is_string($label) ? $label : null;
    }

    public function search(string $q, Locale $locale, int $limit): array
    {
        $needle = mb_strtolower(trim($q));
        $results = [];
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($q)).'%';
        foreach ($this->db->table('ally_profiles')
            ->where('status', AllyStatus::Approved->value)
            ->whereNotNull('published_at')
            ->where('display_name', 'like', $like)
            ->orderBy('display_name')
            ->limit($limit)
            ->get(['id', 'slug', 'type', 'display_name']) as $row) {
            $type = AllyType::from((string) $row->type);
            $slug = (string) $row->slug;
            $results[] = new SeoEntity(SeoEntityType::Ally, (string) $row->id, $slug, (string) $row->display_name, self::allyPaths($type, $slug), []);
        }
        foreach ($this->catalog->listZones() as $zone) {
            if (str_contains(mb_strtolower($zone->name), $needle)) {
                $results[] = $this->zoneEntity($zone);
            }
        }
        foreach (array_keys($this->occasions) as $slug) {
            $name = $this->occasionName($slug, $locale);
            if ($name !== null && str_contains(mb_strtolower($name), $needle)) {
                $results[] = $this->occasion($slug, $locale);
            }
        }

        return array_values(array_filter(array_slice($results, 0, $limit)));
    }

    public function all(): array
    {
        $entities = [];
        foreach ($this->db->table('ally_profiles')
            ->where('status', AllyStatus::Approved->value)
            ->whereNotNull('published_at')
            ->orderBy('slug')
            ->orderBy('id')
            ->get(['id', 'slug', 'type', 'updated_at']) as $row) {
            $type = AllyType::from((string) $row->type);
            $slug = (string) $row->slug;
            $entities[] = new IndexedSeoEntity(SeoEntityType::Ally, (string) $row->id, $slug, $type->value, self::allyPaths($type, $slug), Sql::toDate($row->updated_at));
        }
        foreach ($this->catalog->listZones() as $zone) {
            $entities[] = new IndexedSeoEntity(SeoEntityType::Zone, $zone->id, $zone->slug, null, $this->zoneEntity($zone)->paths, null);
        }
        foreach (array_keys($this->occasions) as $slug) {
            $path = "/occasions/{$slug}";
            $entities[] = new IndexedSeoEntity(SeoEntityType::Occasion, $slug, $slug, null, ['es' => $path, 'en' => $path], null);
        }
        $entities[] = new IndexedSeoEntity(SeoEntityType::Listing, self::LISTING_ID, self::LISTING_ID, null, ['es' => '/allies', 'en' => '/allies'], null);

        return $entities;
    }

    private function ally(string $slug, Locale $locale, ?string $allyType): ?SeoEntity
    {
        $types = $allyType === null ? AllyType::cases() : array_filter([AllyType::tryFrom($allyType) ?? AllyType::fromUrlSegment($allyType)]);
        foreach ($types as $type) {
            $profile = $this->catalog->getProfile($type, $slug);
            if ($profile !== null) {
                return $this->allyEntity($profile, $locale);
            }
        }

        return null;
    }

    private function allyEntity(AllyProfileView $profile, Locale $locale): SeoEntity
    {
        $zone = $profile->zones[0] ?? null;
        $cuisine = $profile->cuisines[0] ?? null;

        return new SeoEntity(
            type: SeoEntityType::Ally,
            id: $profile->id,
            slug: $profile->slug,
            label: $profile->displayName,
            paths: self::allyPaths($profile->type, $profile->slug),
            vars: [
                'title' => $profile->displayName,
                'ally_name' => $profile->displayName,
                'ally_type' => self::ALLY_TYPE_LABELS[$locale->value][$profile->type->value],
                'zone' => $zone === null ? '' : $zone->name,
                'cuisine' => $cuisine?->name->pick($locale) ?? '',
                'price_from' => $profile->priceRange === null ? '' : self::price($profile->priceRange->from, $locale),
                'excerpt' => $profile->headline->pick($locale),
            ],
            imagePath: $profile->avatarPath,
        );
    }

    private function zone(string $slug): ?SeoEntity
    {
        foreach ($this->catalog->listZones() as $zone) {
            if ($zone->slug === $slug) {
                return $this->zoneEntity($zone);
            }
        }

        return null;
    }

    private function zoneEntity(ZoneSummary $zone): SeoEntity
    {
        $path = "/zones/{$zone->slug}";

        return new SeoEntity(SeoEntityType::Zone, $zone->id, $zone->slug, $zone->name, ['es' => $path, 'en' => $path], [
            'title' => $zone->name,
            'zone' => $zone->name,
        ]);
    }

    private function occasion(string $slug, Locale $locale): ?SeoEntity
    {
        $name = $this->occasionName($slug, $locale);
        if ($name === null) {
            return null;
        }
        $path = "/occasions/{$slug}";

        return new SeoEntity(SeoEntityType::Occasion, $slug, $slug, $name, ['es' => $path, 'en' => $path], [
            'title' => $name,
            'occasion' => $name,
        ]);
    }

    private function occasionName(string $slug, Locale $locale): ?string
    {
        $names = $this->occasions[$slug] ?? null;
        if ($names === null) {
            return null;
        }

        return $names[$locale->value] ?? $names[$locale->other()->value] ?? $slug;
    }

    private function listing(Locale $locale): SeoEntity
    {
        $label = $locale === Locale::Es ? 'Chefs, mixólogos y sommeliers' : 'Chefs, mixologists and sommeliers';

        return new SeoEntity(SeoEntityType::Listing, self::LISTING_ID, self::LISTING_ID, $label, ['es' => '/allies', 'en' => '/allies'], ['title' => $label]);
    }

    /** @return array<string, string> */
    private static function allyPaths(AllyType $type, string $slug): array
    {
        return [
            'es' => '/'.$type->urlSegment(Locale::Es).'/'.$slug,
            'en' => '/'.$type->urlSegment(Locale::En).'/'.$slug,
        ];
    }

    /** "$1,250 MXN" (sin centavos si son cero). */
    private static function price(Money $money, Locale $locale): string
    {
        $formatted = $money->format($locale);

        return (str_ends_with($formatted, '.00') ? substr($formatted, 0, -3) : $formatted).' MXN';
    }
}
