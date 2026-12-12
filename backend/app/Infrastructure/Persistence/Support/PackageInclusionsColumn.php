<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Support;

use App\Domain\Ally\AllyType;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Shared\LocalizedText;

/**
 * Columnas de «qué incluye / qué no» de `packages` (P-01): `inclusions` (mapa JSON concepto → incluido) y
 * `inclusions_note_{es,en}`. Las usan el estudio del aliado (escribe y lee) y el catálogo público (lee).
 */
final class PackageInclusionsColumn
{
    /**
     * Inclusiones guardadas. Una fila sin valor (insertada por código que no conoce la columna) se lee con el reparto estándar
     * del tipo de aliado, el mismo con el que la migración completó los paquetes anteriores.
     */
    public static function read(mixed $json, AllyType $type): PackageInclusions
    {
        $map = Sql::map($json);

        return $map === null ? PackageInclusions::standardFor($type) : PackageInclusions::fromMap($map);
    }

    /** Mapa completo en el orden de la lista cerrada (`{"groceries": true, …}`). */
    public static function write(PackageInclusions $inclusions): string
    {
        return Sql::json($inclusions->toMap());
    }

    /** Nota bilingüe tal cual (cadena vacía si no hay). */
    public static function note(mixed $es, mixed $en): LocalizedText
    {
        return new LocalizedText($es === null ? '' : (string) $es, $en === null ? '' : (string) $en);
    }
}
