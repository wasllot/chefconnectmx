<?php

declare(strict_types=1);

namespace Tests\Integration\Studio;

use App\Application\Ports\StudioPackage;
use App\Application\Ports\StudioTier;
use App\Domain\Ally\AllyType;
use App\Domain\Catalog\PackageInclusion as I;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\MexicoTime;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Support\Facades\DB;
use Tests\Support\Time;

/**
 * «Qué incluye / qué no» en el editor de paquetes (P-01) contra MySQL real: se guarda con cada versión del paquete, la nota se
 * traduce como los demás textos y un cliente que no manda las inclusiones no las borra.
 */
final class PackageInclusionsStudioTest extends StudioTestCase
{
    public function test_un_paquete_nuevo_sin_inclusiones_toma_el_reparto_estandar_de_su_tipo(): void
    {
        $id = $this->savePackage($this->threeDishes());

        $package = $this->package($id);
        $this->assertTrue($package->inclusions->equals(PackageInclusions::standardFor(AllyType::Chef)));
        $this->assertEquals(new LocalizedText('', ''), $package->inclusionsNote);
        // En la base queda el mapa completo (todas las claves), no solo lo incluido.
        $this->assertSame(
            array_map(static fn (I $item): string => $item->value, I::cases()),
            array_keys(Sql::map(DB::table('packages')->where('id', $id)->value('inclusions')) ?? []),
        );
    }

    public function test_guarda_lo_que_marca_el_aliado_y_traduce_su_nota(): void
    {
        $id = $this->savePackage($this->threeDishes(), [
            'inclusions' => new PackageInclusions([I::Groceries, I::Tableware, I::Gratuity]),
            'inclusionsNote' => self::es('  Vajilla para 8 invitados  '),
        ]);

        $package = $this->package($id);
        $this->assertSame([I::Groceries, I::Tableware, I::Gratuity], $package->inclusions->included);
        $this->assertEquals(new LocalizedText('Vajilla para 8 invitados', '[en] Vajilla para 8 invitados'), $package->inclusionsNote);
    }

    public function test_si_la_peticion_no_trae_inclusiones_al_editar_se_conservan_las_que_habia(): void
    {
        $dishes = $this->threeDishes();
        $id = $this->savePackage($dishes, [
            'inclusions' => new PackageInclusions([I::Beverages]),
            'inclusionsNote' => new LocalizedText('Vinos incluidos', 'Wines included'),
        ]);

        // Un cliente anterior: no manda inclusiones ni nota.
        $this->savePackage($dishes, ['packageId' => $id, 'name' => self::es('Otro nombre')]);
        $kept = $this->package($id);
        $this->assertSame([I::Beverages], $kept->inclusions->included);
        $this->assertEquals(new LocalizedText('Vinos incluidos', 'Wines included'), $kept->inclusionsNote);

        // Con valores, se reemplazan; una nota vacía la borra.
        $this->savePackage($dishes, [
            'packageId' => $id,
            'inclusions' => new PackageInclusions([I::OnsiteService]),
            'inclusionsNote' => new LocalizedText('', ''),
        ]);
        $changed = $this->package($id);
        $this->assertSame([I::OnsiteService], $changed->inclusions->included);
        $this->assertEquals(new LocalizedText('', ''), $changed->inclusionsNote);
        $this->assertNull(DB::table('packages')->where('id', $id)->value('inclusions_note_es'));
    }

    public function test_lo_contratado_no_cambia_la_version_archivada_conserva_sus_inclusiones(): void
    {
        $this->insertPaidBooking();
        $oldId = $this->world->packageId;
        $before = DB::table('packages')->where('id', $oldId)->value('inclusions');

        $dishes = array_map(static fn ($dish): string => $dish->id, $this->studio($this->world->allyUserId)->dishes);
        $newId = $this->savePackage([$dishes[0], $dishes[1], $dishes[2]], [
            'actor' => $this->world->actors['ally'],
            'packageId' => $oldId,
            'tiers' => [new StudioTier(2, 8, 150_000)],
            'inclusions' => new PackageInclusions([I::Groceries, I::Beverages, I::Vat]),
        ]);

        $this->assertNotSame($oldId, $newId);
        $this->assertSame($before, DB::table('packages')->where('id', $oldId)->value('inclusions'));
        $this->assertSame(
            [I::Groceries, I::Beverages, I::Vat],
            $this->package($newId, $this->world->allyUserId)->inclusions->included,
        );
    }

    private function package(string $id, ?string $userId = null): StudioPackage
    {
        foreach ($this->studio($userId)->packages as $package) {
            if ($package->id === $id) {
                return $package;
            }
        }
        $this->fail("No se encontró el paquete {$id}");
    }

    /** Una reserva pagada del paquete VIP de Mariana (directo en la base: el flujo de reserva tiene sus propias pruebas). */
    private function insertPaidBooking(): void
    {
        $now = Sql::dateTime(Time::now());
        $date = MexicoTime::toLocalDateTime(Time::daysFromNow(30))->date;
        $startsAt = MexicoTime::fromLocalDateTime($date, '19:00');
        $this->assertNotNull($startsAt);
        DB::table('bookings')->insert([
            'id' => '00000000-0000-4000-b000-0000000000f1',
            'folio' => 'CCMX-INCL1',
            'diner_id' => $this->world->dinerId,
            'ally_id' => $this->world->allyId,
            'package_id' => $this->world->packageId,
            'zone_id' => $this->world->zoneId,
            'starts_at' => Sql::dateTime($startsAt),
            'ends_at' => Sql::dateTime(MexicoTime::addHours($startsAt, 3)),
            'address' => 'Calle del Mar 12, Sayulita',
            'guests' => 4,
            'has_health_restrictions' => false,
            'terms_version' => 'terms-test',
            'terms_accepted_at' => $now,
            'price_per_person_cents' => 150_000,
            'total_cents' => 600_000,
            'commission_cents' => 108_000,
            'ally_payout_cents' => 492_000,
            'status' => 'confirmed',
            'acceptance_deadline' => $now,
            'non_refundable' => false,
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'version' => 2,
        ]);
    }
}
