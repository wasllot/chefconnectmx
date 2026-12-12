<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Ports\AllyManagementRepository;
use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\NewAllyApplication;
use App\Application\Ports\NewAllyDocument;
use App\Application\UserRole;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Infrastructure\Persistence\MySqlAllyManagementRepository;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * `MySqlAllyManagementRepository`: solicitudes de alta (CURP y RFC cifrados), reenvío tras un rechazo, estatus, publicación y
 * avisos. Comportamiento esperado: `tests/integration/ally-onboarding-admin.test.ts`.
 */
final class MySqlAllyManagementRepositoryTest extends IntegrationTestCase
{
    private const CURP = 'REXT900101HNEDXH09';

    private const RFC = 'RETH900101AB1';

    private const NEW_ALLY_ID = '00000000-0000-4000-b000-000000000100';

    private World $world;

    private AllyManagementRepository $allies;

    private Encrypter $encrypter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->allies = $this->app->make(AllyManagementRepository::class);
        $this->encrypter = $this->app->make(Encrypter::class);
    }

    public function test_el_proveedor_enlaza_el_adaptador_de_mysql(): void
    {
        $this->assertInstanceOf(MySqlAllyManagementRepository::class, $this->allies);
    }

    public function test_crea_la_solicitud_con_sus_documentos_y_curp_y_rfc_cifrados(): void
    {
        $this->allies->createApplication($this->application());

        $account = $this->allies->findByUserId($this->world->otherDinerId);
        $this->assertNotNull($account);
        $this->assertSame([self::NEW_ALLY_ID, 'thomas-reed', 'Thomas Reed', AllyType::Mixologist, AllyStatus::Pending], [
            $account->id, $account->slug, $account->displayName, $account->type, $account->status,
        ]);
        $this->assertNull($account->publishedAt);
        $this->assertEquals($account, $this->allies->findById(self::NEW_ALLY_ID));
        $this->assertTrue($this->allies->slugExists('thomas-reed'));
        $this->assertFalse($this->allies->slugExists('thomas-reed-2'));

        $profile = DB::table('ally_profiles')->where('id', self::NEW_ALLY_ID)->first();
        $this->assertNotNull($profile);
        $this->assertSame(['', '', '', ''], [$profile->bio_es, $profile->bio_en, $profile->headline_es, $profile->headline_en]);
        $this->assertSame(['en', 'es'], Sql::stringList($profile->languages));
        $this->assertSame([], Sql::stringList($profile->gallery_paths));
        $this->assertSame([3, 'Auto propio', null], [(int) $profile->experience_years, $profile->transport, $profile->certifications]);
        $this->assertSame(Sql::dateTime(Time::now()), Sql::dateTime(Sql::requireDate($profile->created_at)));

        $private = DB::table('ally_private_details')->where('ally_id', self::NEW_ALLY_ID)->first();
        $this->assertNotNull($private);
        $this->assertStringNotContainsString(self::CURP, (string) $private->curp);
        $this->assertStringNotContainsString(self::RFC, (string) $private->rfc);
        $this->assertSame(self::CURP, $this->encrypter->decryptString((string) $private->curp));
        $this->assertSame(self::RFC, $this->encrypter->decryptString((string) $private->rfc));
        $this->assertNull($private->clabe);

        $documents = DB::table('ally_documents')->where('ally_id', self::NEW_ALLY_ID)->orderBy('id')->get();
        $this->assertCount(5, $documents);
        $this->assertSame(
            array_map(static fn (AllyDocumentType $t): string => $t->value, AllyDocumentType::cases()),
            $documents->pluck('type')->all(),
        );
        $this->assertSame('pending', $documents[0]->review_status);
        $this->assertSame('ally-documents/'.self::NEW_ALLY_ID.'/ine.pdf', $documents[0]->storage_path);
    }

    public function test_reenviar_la_solicitud_reemplaza_datos_y_documentos_y_vuelve_a_pendiente(): void
    {
        $this->allies->createApplication($this->application());
        $this->allies->setStatus(self::NEW_ALLY_ID, AllyStatus::Rejected, 'El comprobante de domicilio es ilegible', Time::now());
        // Una CLABE ya capturada se conserva al reenviar.
        $this->app->make(AllyStudioRepository::class)->setPayoutAccount(self::NEW_ALLY_ID, '002010077777777771');

        $this->clock->advanceHours(5);
        $this->allies->resubmitApplication($this->application(
            displayName: 'Thomas Reed Cocteles',
            curp: 'REXT900101HNEDXH10',
            documents: [AllyDocumentType::Ine, AllyDocumentType::ProofOfAddress],
        ));

        $profile = DB::table('ally_profiles')->where('id', self::NEW_ALLY_ID)->first();
        $this->assertNotNull($profile);
        $this->assertSame(['pending', null, 'Thomas Reed Cocteles', 'thomas-reed'], [
            $profile->status, $profile->review_note, $profile->display_name, $profile->slug,
        ]);
        $this->assertSame(Sql::dateTime($this->clock->now()), Sql::dateTime(Sql::requireDate($profile->updated_at)));
        $this->assertSame(2, DB::table('ally_documents')->where('ally_id', self::NEW_ALLY_ID)->count()); // reemplazados
        $private = DB::table('ally_private_details')->where('ally_id', self::NEW_ALLY_ID)->first();
        $this->assertNotNull($private);
        $this->assertSame('REXT900101HNEDXH10', $this->encrypter->decryptString((string) $private->curp));
        $this->assertSame('002010077777777771', $this->encrypter->decryptString((string) $private->clabe));
    }

    public function test_aprobar_fija_la_primera_aprobacion_y_ocultar_conserva_la_publicacion(): void
    {
        $allyId = $this->world->allyId;
        $first = Time::hoursFromNow(1);

        $this->allies->setStatus($allyId, AllyStatus::Approved, null, $first);
        $this->allies->setStatus($allyId, AllyStatus::Hidden, null, Time::hoursFromNow(2));
        $this->assertNotNull($this->allies->findById($allyId)?->publishedAt);
        $this->allies->setStatus($allyId, AllyStatus::Approved, null, Time::hoursFromNow(3));

        $row = DB::table('ally_profiles')->where('id', $allyId)->first();
        $this->assertNotNull($row);
        $this->assertSame('approved', $row->status);
        $this->assertEquals($first, Sql::toDate($row->approved_at));
        $this->assertEquals(Time::now(), Sql::toDate($row->published_at));
    }

    public function test_rechazar_o_dar_de_baja_despublica_el_perfil(): void
    {
        $this->allies->setStatus($this->world->allyId, AllyStatus::Removed, null, Time::now());
        $this->allies->setStatus($this->world->otherAllyId, AllyStatus::Rejected, 'Faltan documentos', Time::now());

        $removed = $this->allies->findById($this->world->allyId);
        $rejected = DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->first();
        $this->assertSame(AllyStatus::Removed, $removed?->status);
        $this->assertNull($removed->publishedAt);
        $this->assertNotNull($rejected);
        $this->assertSame(['rejected', 'Faltan documentos', null], [$rejected->status, $rejected->review_note, $rejected->published_at]);
    }

    public function test_cambia_el_rol_y_publica_o_despublica(): void
    {
        $this->allies->setUserRole($this->world->otherDinerId, UserRole::Ally);
        $this->assertSame('ally', DB::table('users')->where('id', $this->world->otherDinerId)->value('role'));

        $this->allies->setPublished($this->world->allyId, null);
        $this->assertNull($this->allies->findById($this->world->allyId)?->publishedAt);
        $this->allies->setPublished($this->world->allyId, Time::hoursFromNow(4));
        $this->assertEquals(Time::hoursFromNow(4), $this->allies->findById($this->world->allyId)?->publishedAt);
    }

    public function test_registra_avisos_y_devuelve_el_total(): void
    {
        $this->assertSame(1, $this->allies->addWarning($this->world->allyId, 'Pidió pago directo', $this->world->adminId));
        $this->assertSame(2, $this->allies->addWarning($this->world->allyId, 'Reincidió', $this->world->adminId));
        $this->assertSame(2, $this->allies->countWarnings($this->world->allyId));
        $this->assertSame(0, $this->allies->countWarnings($this->world->otherAllyId));
        $this->assertSame(
            [$this->world->adminId],
            DB::table('ally_warnings')->where('ally_id', $this->world->allyId)->distinct()->pluck('registered_by')->all(),
        );
    }

    public function test_buscar_un_aliado_que_no_existe_devuelve_null(): void
    {
        $this->assertNull($this->allies->findById('00000000-0000-4000-b000-000000000999'));
        $this->assertNull($this->allies->findByUserId($this->world->dinerId));
    }

    /**
     * @param  list<AllyDocumentType>|null  $documents
     */
    private function application(
        string $displayName = 'Thomas Reed',
        string $curp = self::CURP,
        ?array $documents = null,
    ): NewAllyApplication {
        return new NewAllyApplication(
            allyId: self::NEW_ALLY_ID,
            userId: $this->world->otherDinerId,
            type: AllyType::Mixologist,
            slug: 'thomas-reed',
            displayName: $displayName,
            experienceYears: 3,
            languages: ['en', 'es'],
            transport: 'Auto propio',
            certifications: null,
            curp: $curp,
            rfc: self::RFC,
            documents: array_map(
                static fn (AllyDocumentType $type): NewAllyDocument => new NewAllyDocument(
                    $type,
                    'ally-documents/'.self::NEW_ALLY_ID.'/'.$type->value.'.pdf',
                    $type->value.'.pdf',
                ),
                $documents ?? AllyDocumentType::cases(),
            ),
        );
    }
}
