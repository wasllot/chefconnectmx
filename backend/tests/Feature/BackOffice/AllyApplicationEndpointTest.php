<?php

declare(strict_types=1);

namespace Tests\Feature\BackOffice;

use App\Domain\Ally\AllyDocumentType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** `POST /api/v1/ally-applications`: alta de aliado por multipart real (acuerdo 3). */
final class AllyApplicationEndpointTest extends BackOfficeApiTestCase
{
    private const PDF = "%PDF-1.7\n1 0 obj\n<<>>\nendobj\n%%EOF\n";

    private const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";

    /**
     * Los cinco documentos como partes del formulario (la foto en JPEG, el resto en PDF).
     *
     * @return array<string, UploadedFile>
     */
    private static function documents(): array
    {
        $parts = [];
        foreach (AllyDocumentType::cases() as $type) {
            $parts[$type->value] = $type === AllyDocumentType::ProfessionalPhoto
                ? UploadedFile::fake()->createWithContent('retrato.jpg', self::JPEG)
                : UploadedFile::fake()->createWithContent("{$type->value}.pdf", self::PDF);
        }

        return $parts;
    }

    /**
     * Como lo manda el front: campos con el nombre del Input, `languages[]`, `yearsOfExperience` como cadena y los nulos omitidos.
     *
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<Response>
     */
    private function submit(array $overrides = []): TestResponse
    {
        $form = array_filter($overrides + [
            'type' => 'mixologist',
            'displayName' => 'Thomas Reed Cocteles',
            'yearsOfExperience' => '5',
            'languages' => ['English', 'Español'],
            'certifications' => 'Bartender certificado',
            'curp' => 'HEGG560427MVZRRL04',
            'rfc' => 'GODE561231GR8',
        ] + self::documents(), static fn (mixed $value): bool => $value !== null);

        return $this->post(self::API.'/ally-applications', $form, ['Accept' => 'application/json']);
    }

    public function test_recibe_la_solicitud_con_sus_cinco_documentos_y_responde_201_con_el_aliado(): void
    {
        $response = $this->actingAsWorld('otherDiner')->submit()->assertCreated();

        $allyId = (string) $response->json('data.allyId');
        $response->assertExactJson(['data' => ['allyId' => $allyId]]);
        $profile = DB::table('ally_profiles')->where('id', $allyId)->first();
        $this->assertNotNull($profile);
        $this->assertSame($this->world->otherDinerId, $profile->user_id);
        $this->assertSame('pending', $profile->status);
        $this->assertSame('mixologist', $profile->type);
        $this->assertSame(5, (int) $profile->experience_years);
        $this->assertSame(['English', 'Español'], json_decode((string) $profile->languages, true));
        $this->assertNull($profile->transport);
        $this->assertSame('Bartender certificado', $profile->certifications);

        $this->assertCount(5, $this->storage->files);
        $stored = DB::table('ally_documents')->where('ally_id', $allyId)->pluck('file_name', 'type')->all();
        $this->assertSame('retrato.jpg', $stored['professional_photo']);
        $this->assertSame('ine.pdf', $stored['ine']);
        foreach ($this->storage->files as $key => $file) {
            $this->assertStringStartsWith("ally-documents/{$this->world->otherDinerId}/", $key);
            $this->assertContains($file['contentType'], ['application/pdf', 'image/jpeg']);
        }
        $this->assertContains('allyApplicationReceived', $this->accountNotifier->types());
    }

    public function test_un_archivo_con_firma_falsa_es_upload_invalid_y_no_se_guarda_nada(): void
    {
        $fake = UploadedFile::fake()->createWithContent('cv.pdf', "MZ\x90\x00\x03 no soy un PDF");

        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['cv' => $fake]), 422, 'upload_invalid');
        // Una foto que en realidad es un PDF tampoco pasa: la fotografía profesional solo admite imágenes.
        $this->assertApiError(
            $this->actingAsWorld('otherDiner')->submit(['professional_photo' => UploadedFile::fake()->createWithContent('yo.jpg', self::PDF)]),
            422,
            'upload_invalid',
        );

        $this->assertSame([], $this->storage->files);
        $this->assertSame(0, DB::table('ally_profiles')->where('user_id', $this->world->otherDinerId)->count());
    }

    public function test_una_parte_de_archivo_rota_es_upload_invalid(): void
    {
        $broken = new UploadedFile(__FILE__, 'ine.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['ine' => $broken]), 422, 'upload_invalid');
        $this->assertSame([], $this->storage->files);
    }

    public function test_las_reglas_de_negocio_responden_con_su_codigo(): void
    {
        $documents = self::documents();
        unset($documents['tax_certificate']);

        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['yearsOfExperience' => '1']), 422, 'experience_below_minimum');
        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['curp' => 'NOVALIDA']), 422, 'invalid_curp');
        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['rfc' => '123']), 422, 'invalid_rfc');
        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['displayName' => 'A']), 422, 'validation_failed');

        $missing = $this->actingAsWorld('otherDiner')->post(self::API.'/ally-applications', [
            'type' => 'mixologist',
            'displayName' => 'Thomas Reed Cocteles',
            'yearsOfExperience' => '5',
            'curp' => 'HEGG560427MVZRRL04',
            'rfc' => 'GODE561231GR8',
        ] + $documents, ['Accept' => 'application/json']);
        $this->assertApiError($missing, 422, 'ally_application_invalid');
        $missing->assertJsonPath('error.details.missing', ['tax_certificate']);

        $this->assertSame(0, DB::table('ally_profiles')->where('user_id', $this->world->otherDinerId)->count());
    }

    public function test_valida_la_forma_de_los_campos(): void
    {
        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['yearsOfExperience' => 'cinco']), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(['type' => 'barista']), 422, 'validation_failed');
        $response = $this->actingAsWorld('otherDiner')->submit(['yearsOfExperience' => null]);
        $this->assertApiError($response, 422, 'validation_failed');
        $this->assertIsArray($response->json('error.details.fields.yearsOfExperience'));
    }

    public function test_una_segunda_solicitud_vigente_se_rechaza_y_exige_sesion(): void
    {
        $this->actingAsWorld('otherDiner')->submit()->assertCreated();
        $this->assertApiError($this->actingAsWorld('otherDiner')->submit(), 422, 'ally_application_invalid');
        // Un aliado ya aprobado tampoco puede volver a aplicar.
        $this->assertApiError($this->actingAsWorld('ally')->submit(), 422, 'ally_application_invalid');

        $this->assertApiError($this->asGuest()->submit(), 401, 'unauthenticated');
    }
}
