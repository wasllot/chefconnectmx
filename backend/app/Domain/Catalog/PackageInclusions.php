<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Ally\AllyType;

/**
 * «Qué incluye / qué no» de un paquete (P-01): para cada concepto de la lista cerrada `PackageInclusion`, si va incluido en el
 * precio publicado. Inmutable; guarda solo lo incluido y todo lo demás cuenta como «no incluido» (lo conservador: un concepto
 * nuevo que un paquete viejo no declaró nunca aparece como incluido por sorpresa).
 */
final readonly class PackageInclusions
{
    /** @var list<PackageInclusion> Incluidos, sin repetir y en el orden de `PackageInclusion::cases()`. */
    public array $included;

    /**
     * @param  list<PackageInclusion>  $included
     */
    public function __construct(array $included = [])
    {
        $this->included = array_values(array_filter(
            PackageInclusion::cases(),
            static fn (PackageInclusion $item): bool => in_array($item, $included, true),
        ));
    }

    /**
     * Reparto estándar por tipo de aliado. Es el que se propone a un paquete nuevo y con el que se completaron los paquetes que
     * existían antes de las inclusiones estructuradas: compras, servicio en sitio, limpieza y equipo van incluidos; bebidas,
     * vajilla, meseros, propina e IVA, aparte. En mixología y sommelería la bebida y la cristalería SON el servicio.
     */
    public static function standardFor(AllyType $type): self
    {
        $base = [
            PackageInclusion::Groceries,
            PackageInclusion::OnsiteService,
            PackageInclusion::KitchenCleanup,
            PackageInclusion::CookingEquipment,
        ];

        return new self($type === AllyType::Chef
            ? $base
            : [...$base, PackageInclusion::Tableware, PackageInclusion::Beverages]);
    }

    /**
     * Desde un mapa `concepto → incluido` (la columna JSON o el cuerpo de la petición). Las claves desconocidas se ignoran (una
     * versión más nueva pudo agregar conceptos) y solo un `true` estricto cuenta como incluido.
     *
     * @param  array<array-key, mixed>  $map
     */
    public static function fromMap(array $map): self
    {
        $included = [];
        foreach ($map as $key => $value) {
            $item = is_string($key) ? PackageInclusion::tryFrom($key) : null;
            if ($item !== null && $value === true) {
                $included[] = $item;
            }
        }

        return new self($included);
    }

    public function includes(PackageInclusion $item): bool
    {
        return in_array($item, $this->included, true);
    }

    /**
     * Lo que NO va incluido, en orden.
     *
     * @return list<PackageInclusion>
     */
    public function excluded(): array
    {
        return array_values(array_filter(
            PackageInclusion::cases(),
            fn (PackageInclusion $item): bool => ! $this->includes($item),
        ));
    }

    /**
     * Todos los conceptos, en orden, con su valor (así se guarda en la base).
     *
     * @return array<string, bool>
     */
    public function toMap(): array
    {
        $map = [];
        foreach (PackageInclusion::cases() as $item) {
            $map[$item->value] = $this->includes($item);
        }

        return $map;
    }

    public function equals(self $other): bool
    {
        return $this->included === $other->included;
    }
}
