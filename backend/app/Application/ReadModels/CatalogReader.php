<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyType;

/** Lado de lectura del catálogo. Solo expone aliados aprobados y publicados (salvo `getBookingContext`). */
interface CatalogReader
{
    /**
     * @return list<AllyListItem>
     */
    public function search(CatalogFilters $filters): array;

    public function getProfile(AllyType $type, string $slug): ?AllyProfileView;

    /**
     * Slugs y tipos de todos los aliados aprobados (sitemap y generación estática).
     *
     * @return list<PublicSlug>
     */
    public function listPublicSlugs(): array;

    /** El aliado y el paquete (aunque el aliado no esté publicado) para validar una solicitud; `null` si no existen o no son de ese aliado. */
    public function getBookingContext(string $allyId, string $packageId): ?BookingContext;

    /**
     * @return list<ZoneSummary>
     */
    public function listZones(): array;

    /**
     * @return list<CuisineSummary>
     */
    public function listCuisines(): array;
}
