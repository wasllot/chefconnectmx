<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\AllyProfileView;
use App\Application\ReadModels\BookingContext;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CatalogReader;
use App\Application\ReadModels\CuisineSummary;
use App\Application\ReadModels\PublicSlug;
use App\Application\ReadModels\ZoneSummary;
use App\Domain\Ally\AllyType;

/** Lector del catálogo en memoria: fija exactamente lo que el controlador presenta y recuerda qué filtros recibió. */
final class FakeCatalogReader implements CatalogReader
{
    /** @var list<AllyListItem> */
    public array $allies = [];

    /** @var array<string, AllyProfileView> "tipo/slug" → perfil */
    public array $profiles = [];

    /** @var list<PublicSlug> */
    public array $slugs = [];

    /** @var list<ZoneSummary> */
    public array $zones = [];

    /** @var list<CuisineSummary> */
    public array $cuisines = [];

    public ?CatalogFilters $lastFilters = null;

    /** @var list<string> */
    public array $profileLookups = [];

    public function search(CatalogFilters $filters): array
    {
        $this->lastFilters = $filters;

        return $this->allies;
    }

    public function getProfile(AllyType $type, string $slug): ?AllyProfileView
    {
        $this->profileLookups[] = "{$type->value}/{$slug}";

        return $this->profiles["{$type->value}/{$slug}"] ?? null;
    }

    public function listPublicSlugs(): array
    {
        return $this->slugs;
    }

    public function getBookingContext(string $allyId, string $packageId): ?BookingContext
    {
        return null;
    }

    public function listZones(): array
    {
        return $this->zones;
    }

    public function listCuisines(): array
    {
        return $this->cuisines;
    }
}
