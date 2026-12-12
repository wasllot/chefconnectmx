<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\Media\MediaAsset;
use DateTimeImmutable;

/** Biblioteca de medios (lado de escritura) y registro de usos. */
interface MediaRepository
{
    /** Medio no borrado, o null. */
    public function find(string $id): ?MediaAsset;

    /** Medio no borrado con ese contenido (evita subir dos veces el mismo archivo). */
    public function findBySha256(string $sha256): ?MediaAsset;

    /**
     * Medios no borrados por id (los que no existan no aparecen).
     *
     * @param  list<string>  $ids
     * @return array<string, MediaAsset>
     */
    public function findMany(array $ids): array;

    public function insert(MediaAsset $asset): void;

    public function update(MediaAsset $asset): void;

    public function softDelete(string $id, DateTimeImmutable $now): void;

    /**
     * Reemplaza los medios que usa una entidad (los ids inexistentes se ignoran).
     *
     * @param  list<string>  $assetIds
     */
    public function replaceUsages(string $entityType, string $entityId, array $assetIds): void;

    /** @return list<MediaUsageRef> */
    public function usages(string $assetId): array;
}
