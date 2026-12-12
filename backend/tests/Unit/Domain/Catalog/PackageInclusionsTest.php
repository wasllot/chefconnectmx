<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog;

use App\Domain\Ally\AllyType;
use App\Domain\Catalog\PackageInclusion as I;
use App\Domain\Catalog\PackageInclusions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** «Qué incluye / qué no» de un paquete (P-01): lista cerrada, orden fijo y lectura conservadora. */
final class PackageInclusionsTest extends TestCase
{
    #[Test]
    public function la_lista_cerrada_tiene_los_conceptos_minimos_en_el_orden_en_que_se_muestran(): void
    {
        $this->assertSame(
            ['groceries', 'onsite_service', 'kitchen_cleanup', 'cooking_equipment', 'tableware', 'beverages', 'serving_staff', 'gratuity', 'vat'],
            array_map(static fn (I $item): string => $item->value, I::cases()),
        );
    }

    #[Test]
    public function ordena_y_quita_repetidos_sin_importar_como_lleguen(): void
    {
        $inclusions = new PackageInclusions([I::Vat, I::Groceries, I::Vat, I::Beverages]);

        $this->assertSame([I::Groceries, I::Beverages, I::Vat], $inclusions->included);
        $this->assertTrue($inclusions->includes(I::Beverages));
        $this->assertFalse($inclusions->includes(I::Gratuity));
        $this->assertSame(
            [I::OnsiteService, I::KitchenCleanup, I::CookingEquipment, I::Tableware, I::ServingStaff, I::Gratuity],
            $inclusions->excluded(),
        );
    }

    #[Test]
    public function el_reparto_estandar_del_chef_deja_aparte_bebidas_vajilla_meseros_propina_e_iva(): void
    {
        $chef = PackageInclusions::standardFor(AllyType::Chef);

        $this->assertSame([I::Groceries, I::OnsiteService, I::KitchenCleanup, I::CookingEquipment], $chef->included);
        $this->assertSame([I::Tableware, I::Beverages, I::ServingStaff, I::Gratuity, I::Vat], $chef->excluded());
    }

    #[Test]
    public function en_mixologia_y_sommeleria_la_bebida_y_la_cristaleria_son_el_servicio(): void
    {
        foreach ([AllyType::Mixologist, AllyType::Sommelier] as $type) {
            $drinks = PackageInclusions::standardFor($type);
            $this->assertTrue($drinks->includes(I::Beverages), $type->value);
            $this->assertTrue($drinks->includes(I::Tableware), $type->value);
            $this->assertSame([I::ServingStaff, I::Gratuity, I::Vat], $drinks->excluded(), $type->value);
        }
    }

    #[Test]
    public function el_mapa_guardado_tiene_todos_los_conceptos_y_se_lee_igual(): void
    {
        $inclusions = new PackageInclusions([I::OnsiteService, I::Gratuity]);

        $map = $inclusions->toMap();

        $this->assertSame(array_map(static fn (I $item): string => $item->value, I::cases()), array_keys($map));
        $this->assertTrue($map['onsite_service']);
        $this->assertFalse($map['groceries']);
        $this->assertTrue(PackageInclusions::fromMap($map)->equals($inclusions));
    }

    #[Test]
    public function al_leer_ignora_conceptos_desconocidos_y_solo_un_true_cuenta_como_incluido(): void
    {
        $inclusions = PackageInclusions::fromMap([
            'groceries' => true,
            'beverages' => 'true',
            'vat' => 1,
            'tableware' => false,
            'helicopter' => true,
            0 => true,
        ]);

        $this->assertSame([I::Groceries], $inclusions->included);
    }

    #[Test]
    public function un_concepto_que_un_paquete_no_declaro_cuenta_como_no_incluido(): void
    {
        // Un paquete guardado antes de que existiera un concepto nunca lo muestra como incluido por sorpresa.
        $this->assertFalse(PackageInclusions::fromMap(['groceries' => true])->includes(I::ServingStaff));
        $this->assertSame([], (new PackageInclusions)->included);
    }
}
