<?php

declare(strict_types=1);

namespace Tests\Feature\BackOffice;

use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Moderation\SubmitAllyApplication;
use App\Application\UseCases\Moderation\SubmitAllyApplicationInput;
use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutInput;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyType;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Descargas del panel: documentos privados (`GET /admin/documents/{id}`) y exportación contable (`GET /admin/payouts/export`). */
final class AdminDownloadsTest extends BackOfficeApiTestCase
{
    private const PDF = "%PDF-1.4\n% documento de prueba\n";

    private const PNG = "\x89PNG\r\n\x1a\n-foto-";

    private const BOM = "\xEF\xBB\xBF";

    /**
     * Solicitud de Thomas con su INE como «INE Ñandú.pdf». Devuelve el id de cada documento por tipo.
     *
     * @return array<string, string>
     */
    private function applyWithDocuments(): array
    {
        $files = [];
        foreach (AllyDocumentType::cases() as $type) {
            $files[$type->value] = match ($type) {
                AllyDocumentType::Ine => new UploadedFile('INE Ñandú.pdf', 'application/pdf', self::PDF),
                AllyDocumentType::ProfessionalPhoto => new UploadedFile('yo.png', 'image/png', self::PNG),
                default => new UploadedFile("{$type->value}.pdf", 'application/pdf', self::PDF),
            };
        }
        $allyId = $this->service(SubmitAllyApplication::class)->execute(new SubmitAllyApplicationInput(
            actor: $this->world->actors['otherDiner'],
            type: AllyType::Mixologist,
            displayName: 'Thomas Reed Cocteles',
            yearsOfExperience: 5,
            languages: ['English'],
            transport: null,
            certifications: null,
            curp: 'HEGG560427MVZRRL04',
            rfc: 'GODE561231GR8',
            files: $files,
        ))->unwrap();

        /** @var array<string, string> $ids */
        $ids = DB::table('ally_documents')->where('ally_id', $allyId)->pluck('id', 'type')->all();

        return $ids;
    }

    // ---- documentos privados --------------------------------------------------------------------

    public function test_descarga_un_documento_privado_con_su_tipo_y_nombre_original_aunque_se_pida_json(): void
    {
        $documents = $this->applyWithDocuments();

        $response = $this->actingAsWorld('admin')->getJson(self::API.'/admin/documents/'.$documents['ine'])->assertOk();

        $this->assertSame(self::PDF, $response->getContent());
        $response->assertHeader('Content-Type', 'application/pdf');
        // Nombre original en UTF-8 (`filename*`) y una versión ASCII para clientes viejos.
        $response->assertHeader(
            'Content-Disposition',
            "inline; filename=\"INE __and__.pdf\"; filename*=utf-8''".rawurlencode('INE Ñandú.pdf'),
        );
        $this->assertTrue($this->logger->has('info', 'Documento de aliado abierto'));

        $photo = $this->actingAsWorld('admin')->get(self::API.'/admin/documents/'.$documents['professional_photo'])->assertOk();
        $this->assertSame(self::PNG, $photo->getContent());
        $photo->assertHeader('Content-Type', 'image/png');
        $photo->assertHeader('Content-Disposition', 'inline; filename=yo.png');
    }

    public function test_un_documento_que_no_existe_o_cuyo_archivo_falta_es_404(): void
    {
        $documents = $this->applyWithDocuments();
        $this->assertApiError(
            $this->actingAsWorld('admin')->getJson(self::API.'/admin/documents/00000000-0000-4000-8000-0000000000dd'),
            404,
            'not_found',
        );

        $this->storage->files = [];
        $this->assertApiError($this->actingAsWorld('admin')->getJson(self::API.'/admin/documents/'.$documents['cv']), 404, 'not_found');
    }

    public function test_los_documentos_solo_los_abre_el_administrador(): void
    {
        $documents = $this->applyWithDocuments();

        foreach (['diner', 'otherDiner', 'ally'] as $who) {
            $this->assertApiError($this->actingAsWorld($who)->getJson(self::API.'/admin/documents/'.$documents['ine']), 403, 'forbidden');
        }
        $this->assertApiError($this->asGuest()->getJson(self::API.'/admin/documents/'.$documents['ine']), 401, 'unauthenticated');
        $this->assertFalse($this->logger->has('info', 'Documento de aliado abierto'));
    }

    // ---- exportación de liquidaciones -----------------------------------------------------------

    public function test_exporta_las_liquidaciones_pendientes_en_csv_con_bom_y_nombre_con_la_fecha_del_reloj(): void
    {
        $a = $this->completedBooking(self::localAt(30));
        $this->clock->set(MexicoTime::addHours($a['endsAt'], 49));
        $date = $this->clock->now()->format('Y-m-d');

        $response = $this->actingAsWorld('admin')->getJson(self::API.'/admin/payouts/export?kind=due')->assertOk();

        $response->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $response->assertHeader('Content-Disposition', "attachment; filename=\"liquidaciones-due-{$date}.csv\"");
        $this->assertSame(
            self::BOM."aliado,clabe,reservas,bruto_mxn,cargos_pendientes_mxn,neto_estimado_mxn,folios\r\n"
            ."Mariana Ortega,,1,6396.00,0.00,6396.00,{$a['folio']}\r\n",
            $response->getContent(),
        );
        $this->assertExported('due');
    }

    public function test_exporta_las_liquidaciones_registradas_por_omision(): void
    {
        $a = $this->completedBooking(self::localAt(30));
        $this->clock->set(MexicoTime::addHours($a['endsAt'], 49));
        $payoutId = $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            allyId: $this->world->allyId,
            bookingIds: [$a['bookingId']],
            transferReference: '=SPEI-77',
            actor: $this->world->actors['admin'],
            paidAt: new DateTimeImmutable('2027-02-12T05:30:00.000Z'), // 11 de febrero, hora de México
        ))->unwrap()->payoutId;
        $date = $this->clock->now()->format('Y-m-d');

        $response = $this->actingAsWorld('admin')->get(self::API.'/admin/payouts/export')->assertOk();

        $response->assertHeader('Content-Disposition', "attachment; filename=\"liquidaciones-paid-{$date}.csv\"");
        $this->assertSame(
            self::BOM."id,fecha_pago,aliado,monto_mxn,referencia_transferencia,folios\r\n"
            ."{$payoutId},2027-02-11,Mariana Ortega,6396.00,'=SPEI-77,{$a['folio']}\r\n",
            $response->getContent(),
        );
        $this->assertExported('paid');
    }

    public function test_la_exportacion_es_solo_del_administrador_y_valida_el_tipo(): void
    {
        $this->assertApiError($this->actingAsWorld('admin')->getJson(self::API.'/admin/payouts/export?kind=todo'), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('ally')->getJson(self::API.'/admin/payouts/export?kind=due'), 403, 'forbidden');
        $this->assertApiError($this->asGuest()->getJson(self::API.'/admin/payouts/export?kind=due'), 401, 'unauthenticated');
        $this->assertFalse($this->logger->has('info', 'Exportación de liquidaciones'));
    }

    /** El log registra qué se exportó y quién. */
    private function assertExported(string $kind): void
    {
        $entries = array_values(array_filter(
            $this->logger->entries,
            static fn (array $entry): bool => $entry['message'] === 'Exportación de liquidaciones',
        ));
        $this->assertCount(1, $entries);
        $this->assertSame('info', $entries[0]['level']);
        $this->assertSame(['kind' => $kind, 'adminId' => $this->world->adminId], $entries[0]['context']);
    }
}
