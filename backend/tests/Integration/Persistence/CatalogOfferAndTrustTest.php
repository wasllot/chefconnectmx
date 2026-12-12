<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\CatalogFilters;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\VerificationCheck;
use App\Domain\Catalog\PackageInclusion as I;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Shared\LocalizedText;
use App\Infrastructure\Persistence\MySqlCatalogReader;
use App\Infrastructure\Persistence\Support\PackageInclusionsColumn;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Oferta y confianza en el catálogo público (F5): total estimado por número de invitados (P-01), «qué incluye / qué no» de
 * cada paquete (P-01) y qué se verificó del aliado (P-02), contra MySQL real con el escenario base (Mariana: paquete VIP de 2 a
 * 10 personas, $1,500 de 2 a 4 y $1,300 de 5 a 10).
 */
final class CatalogOfferAndTrustTest extends IntegrationTestCase
{
    private World $world;

    private MySqlCatalogReader $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->catalog = $this->app->make(MySqlCatalogReader::class);
    }

    // ---- total estimado (P-01) -----------------------------------------------------------------

    public function test_sin_filtro_de_invitados_la_tarjeta_no_trae_total_estimado(): void
    {
        $this->assertNull($this->mariana(new CatalogFilters)?->guestEstimate);
    }

    public function test_el_total_usa_el_escalon_que_le_toca_al_numero_de_invitados(): void
    {
        $four = $this->mariana(new CatalogFilters(guests: 4))?->guestEstimate;
        $this->assertSame([4, 600_000, 600_000], [$four?->guests, $four?->from->cents, $four?->to->cents]);

        $five = $this->mariana(new CatalogFilters(guests: 5))?->guestEstimate;
        $this->assertSame([650_000, 650_000], [$five?->from->cents, $five?->to->cents]);
    }

    public function test_con_varios_paquetes_va_del_total_mas_bajo_al_mas_alto_y_solo_cuenta_los_que_admiten_al_grupo(): void
    {
        // Taquiza de 4 a 20 personas a $700 y una cena íntima de 2 a 4 (no admite 6) a $3,000; una inactiva no cuenta.
        $this->insertPackage('00000000-0000-4000-c000-000000000001', 4, 20, [[4, 20, 70_000]]);
        $this->insertPackage('00000000-0000-4000-c000-000000000002', 2, 4, [[2, 4, 300_000]]);
        $this->insertPackage('00000000-0000-4000-c000-000000000003', 2, 20, [[2, 20, 10_000]], active: false);

        $six = $this->mariana(new CatalogFilters(guests: 6))?->guestEstimate;

        $this->assertSame([6, 420_000, 780_000], [$six?->guests, $six?->from->cents, $six?->to->cents]);
    }

    // ---- qué incluye / qué no (P-01) -----------------------------------------------------------

    public function test_el_paquete_trae_sus_inclusiones_y_su_nota(): void
    {
        DB::table('packages')->where('id', $this->world->packageId)->update([
            'inclusions' => PackageInclusionsColumn::write(new PackageInclusions([I::Groceries, I::ServingStaff])),
            'inclusions_note_es' => 'Meseros para más de 8',
            'inclusions_note_en' => null,
        ]);

        $package = $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->packages[0] ?? null;

        $this->assertSame([I::Groceries, I::ServingStaff], $package?->inclusions->included);
        $this->assertEquals(new LocalizedText('Meseros para más de 8', ''), $package->inclusionsNote);
    }

    public function test_sin_inclusiones_guardadas_usa_el_reparto_estandar_y_sin_nota_es_null(): void
    {
        DB::table('packages')->where('id', $this->world->packageId)->update(['inclusions' => null]);

        $package = $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->packages[0] ?? null;

        $this->assertTrue($package?->inclusions->equals(PackageInclusions::standardFor(AllyType::Chef)));
        $this->assertNull($package->inclusionsNote);
    }

    // ---- qué se verificó (P-02) ----------------------------------------------------------------

    public function test_muestra_solo_los_puntos_con_evidencia_y_la_fecha_de_aprobacion(): void
    {
        $approvedAt = new DateTimeImmutable('2026-11-20T17:05:00.250Z');
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['approved_at' => Sql::dateTime($approvedAt)]);
        $this->insertPrivateDetails(curp: 'OEMM900312MNTRRR05', rfc: null, clabe: '002010077777777771');
        $this->insertDocuments(['ine', 'cv', 'tax_certificate']);
        // Un documento rechazado no cuenta.
        $this->insertDocuments(['proof_of_address'], 'rejected');

        $verification = $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->verification;

        $this->assertEquals($approvedAt, $verification?->reviewedAt);
        // Sin RFC no se afirma «CURP y RFC»; sin domicilio válido, tampoco el domicilio. Mariana tiene 8 años y su CV.
        $this->assertSame(
            [VerificationCheck::Identity, VerificationCheck::Experience, VerificationCheck::PayoutAccount],
            $verification->checks,
        );
    }

    public function test_con_el_alta_completa_se_afirman_los_cinco_puntos(): void
    {
        $this->insertPrivateDetails(curp: 'OEMM900312MNTRRR05', rfc: 'OEMM900312AB1', clabe: '002010077777777771');
        $this->insertDocuments(['ine', 'proof_of_address', 'cv', 'professional_photo', 'tax_certificate']);

        $this->assertSame(
            VerificationCheck::cases(),
            $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->verification->checks,
        );
    }

    public function test_los_anos_de_experiencia_por_debajo_del_minimo_no_se_afirman(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['experience_years' => 1]);
        $this->insertDocuments(['cv']);

        $this->assertNotContains(
            VerificationCheck::Experience,
            $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->verification->checks ?? [],
        );
    }

    // ---- auxiliares ----------------------------------------------------------------------------

    private function mariana(CatalogFilters $filters): ?AllyListItem
    {
        foreach ($this->catalog->search($filters) as $ally) {
            if ($ally->slug === 'mariana-ortega') {
                return $ally;
            }
        }

        return null;
    }

    /** @param  list<array{int, int, int}>  $tiers  [desde, hasta, centavos por persona] */
    private function insertPackage(string $id, int $min, int $max, array $tiers, bool $active = true): void
    {
        $now = Sql::dateTime(Time::now());
        DB::table('packages')->insert([
            'id' => $id,
            'ally_id' => $this->world->allyId,
            'position' => 5,
            'name_es' => 'Otro',
            'name_en' => 'Other',
            'description_es' => '',
            'description_en' => '',
            'duration_minutes' => 120,
            'min_guests' => $min,
            'max_guests' => $max,
            'active' => $active,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach ($tiers as [$from, $to, $cents]) {
            DB::table('package_price_tiers')->insert([
                'id' => sprintf('00000000-0000-4000-e000-%012d', DB::table('package_price_tiers')->count() + 1),
                'package_id' => $id,
                'min_guests' => $from,
                'max_guests' => $to,
                'price_per_person_cents' => $cents,
            ]);
        }
    }

    private function insertPrivateDetails(?string $curp, ?string $rfc, ?string $clabe): void
    {
        $crypt = $this->app->make(Encrypter::class);
        DB::table('ally_private_details')->insert([
            'ally_id' => $this->world->allyId,
            'curp' => $curp === null ? null : $crypt->encryptString($curp),
            'rfc' => $rfc === null ? null : $crypt->encryptString($rfc),
            'clabe' => $clabe === null ? null : $crypt->encryptString($clabe),
            'updated_at' => Sql::dateTime(Time::now()),
        ]);
    }

    /** @param  list<string>  $types */
    private function insertDocuments(array $types, string $status = 'pending'): void
    {
        foreach ($types as $type) {
            DB::table('ally_documents')->insert([
                'id' => sprintf('00000000-0000-4000-d000-%012d', DB::table('ally_documents')->count() + 1),
                'ally_id' => $this->world->allyId,
                'type' => $type,
                'storage_path' => "user/{$type}.pdf",
                'file_name' => "{$type}.pdf",
                'review_status' => $status,
                'created_at' => Sql::dateTime(Time::now()),
            ]);
        }
    }
}
