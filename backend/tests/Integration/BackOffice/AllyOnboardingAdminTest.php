<?php

declare(strict_types=1);

namespace Tests\Integration\BackOffice;

use App\Application\Actor;
use App\Application\Ports\ClaimStatus;
use App\Application\ReadModels\AllyAdminRow;
use App\Application\ReadModels\AllyApplicationDocumentView;
use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\CatalogFilters;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Moderation\ApplicationDecision;
use App\Application\UseCases\Moderation\RecordExternalContractingWarning;
use App\Application\UseCases\Moderation\RecordExternalContractingWarningInput;
use App\Application\UseCases\Moderation\ReviewAllyApplication;
use App\Application\UseCases\Moderation\ReviewAllyApplicationInput;
use App\Application\UseCases\Moderation\SetAllyVisibility;
use App\Application\UseCases\Moderation\SetAllyVisibilityInput;
use App\Application\UseCases\Moderation\SubmitAllyApplication;
use App\Application\UseCases\Moderation\SubmitAllyApplicationInput;
use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutInput;
use App\Application\UseCases\Reviews\SubmitReview;
use App\Application\UseCases\Reviews\SubmitReviewInput;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Shared\Locale;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;

/** Alta de aliados, moderación y lecturas del panel (porta `tests/integration/ally-onboarding-admin.test.ts`). */
final class AllyOnboardingAdminTest extends BackOfficeTestCase
{
    private const PDF = "\x25\x50\x44\x46\x2d\x31\x2e\x34";

    private const PNG = "\x89\x50\x4e\x47\x0d\x0a\x1a\x0a";

    private const EXE = "\x4d\x5a\x90\x00\x03";

    /**
     * Los cinco documentos válidos (la foto en PNG, el resto en PDF).
     *
     * @return array<string, UploadedFile>
     */
    private static function completeFiles(): array
    {
        $files = [];
        foreach (AllyDocumentType::cases() as $type) {
            $photo = $type === AllyDocumentType::ProfessionalPhoto;
            $files[$type->value] = new UploadedFile($type->value.($photo ? '.png' : '.pdf'), 'x', $photo ? self::PNG : self::PDF);
        }

        return $files;
    }

    /**
     * Solicitud válida de Thomas Reed (un comensal que quiere ser aliado).
     *
     * @param  array<string, mixed>  $overrides
     */
    private function application(array $overrides = []): SubmitAllyApplicationInput
    {
        $fields = $overrides + [
            'actor' => $this->world->actors['otherDiner'],
            'type' => AllyType::Mixologist,
            'displayName' => 'Thomas Reed Cocteles',
            'yearsOfExperience' => 5,
            'languages' => ['English', 'Español'],
            'transport' => 'Auto propio',
            'certifications' => null,
            'curp' => 'HEGG560427MVZRRL04',
            'rfc' => 'GODE561231GR8',
            'files' => self::completeFiles(),
        ];

        return new SubmitAllyApplicationInput(...$fields);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return Result<string>
     */
    private function submit(array $overrides = []): Result
    {
        return $this->service(SubmitAllyApplication::class)->execute($this->application($overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function apply(array $overrides = []): string
    {
        $result = $this->submit($overrides);
        $this->assertTrue($result->isOk(), 'la solicitud debía ser válida: '.self::code($result));

        return $result->value();
    }

    /** @return list<object> */
    private function profilesOfOtherDiner(): array
    {
        return DB::table('ally_profiles')->select('id')->where('user_id', $this->world->otherDinerId)->get()->all();
    }

    /** @return list<string> */
    private function mixologistSlugs(): array
    {
        return $this->catalogSlugs(new CatalogFilters(type: AllyType::Mixologist));
    }

    // ---- solicitud de alta de aliado ------------------------------------------------------------

    public function test_guarda_los_datos_y_los_cinco_documentos_en_almacenamiento_privado_y_avisa_al_equipo(): void
    {
        $allyId = $this->apply();

        $profile = DB::table('ally_profiles')->where('id', $allyId)->first();
        $this->assertNotNull($profile);
        $this->assertSame('pending', $profile->status);
        $this->assertSame('thomas-reed-cocteles', $profile->slug);
        $this->assertSame('mixologist', $profile->type);
        $this->assertNull($profile->published_at);
        // CURP y RFC se guardan cifrados (en el TS iban en claro en una tabla privada); el lector del panel los descifra.
        $private = DB::table('ally_private_details')->where('ally_id', $allyId)->first();
        $this->assertNotNull($private);
        $this->assertNotSame('HEGG560427MVZRRL04', $private->curp);
        $this->assertNotSame('GODE561231GR8', $private->rfc);

        $this->assertCount(5, $this->storage->files);
        foreach (array_keys($this->storage->files) as $key) {
            $this->assertStringStartsWith("ally-documents/{$this->world->otherDinerId}/", $key);
        }
        $this->assertContains('allyApplicationReceived', $this->accountNotifier->types());

        $view = $this->admin()->listApplications([AllyStatus::Pending])[0] ?? null;
        $this->assertNotNull($view);
        $this->assertSame('Thomas Reed Cocteles', $view->displayName);
        $this->assertSame('thomas.reed@example.test', $view->applicantEmail);
        $this->assertSame('HEGG560427MVZRRL04', $view->curp);
        $this->assertSame('GODE561231GR8', $view->rfc);
        $types = array_map(static fn (AllyApplicationDocumentView $d): string => $d->type->value, $view->documents);
        $expected = array_map(static fn (AllyDocumentType $t): string => $t->value, AllyDocumentType::cases());
        sort($types);
        sort($expected);
        $this->assertSame($expected, $types);
        $this->assertSame(1, $this->admin()->counts($this->clock->now(), 48)->pendingApplications);
        $this->assertCount(0, $this->mixologistSlugs()); // todavía no es visible
    }

    public function test_exige_2_anos_de_experiencia_los_cinco_documentos_y_curp_rfc_con_formato_valido(): void
    {
        $withoutPhoto = self::completeFiles();
        unset($withoutPhoto[AllyDocumentType::ProfessionalPhoto->value]);

        $this->assertSame('experience_below_minimum', self::code($this->submit(['yearsOfExperience' => 1])));
        $this->assertSame('ally_application_invalid', self::code($this->submit(['files' => $withoutPhoto])));
        $this->assertSame('invalid_curp', self::code($this->submit(['curp' => 'NOVALIDA'])));
        $this->assertSame('invalid_rfc', self::code($this->submit(['rfc' => '123'])));
        $this->assertSame('validation_failed', self::code($this->submit(['displayName' => 'A'])));
        $this->assertCount(0, $this->profilesOfOtherDiner());
    }

    public function test_verifica_los_archivos_por_su_contenido_real_rechaza_ejecutables_y_una_foto_en_pdf_no_guarda_nada(): void
    {
        $files = self::completeFiles();

        $this->assertSame('upload_invalid', self::code($this->submit([
            'files' => [...$files, 'cv' => new UploadedFile('cv.pdf', 'application/pdf', self::EXE)],
        ])));
        $this->assertSame('upload_invalid', self::code($this->submit([
            'files' => [...$files, 'professional_photo' => new UploadedFile('f.png', 'image/png', self::PDF)],
        ])));
        $this->assertCount(0, $this->storage->files);
        $this->assertCount(0, $this->profilesOfOtherDiner());
    }

    public function test_si_el_almacenamiento_falla_no_queda_una_solicitud_a_medias(): void
    {
        $this->storage->failUploads = true;

        $this->assertSame('upload_failed', self::code($this->submit()));
        $this->assertCount(0, $this->profilesOfOtherDiner());
        $this->assertTrue($this->logger->has('error', 'No se pudo guardar un documento del aliado'));
    }

    public function test_no_se_puede_enviar_una_segunda_solicitud_mientras_la_primera_sigue_vigente(): void
    {
        $this->apply();

        $this->assertSame('ally_application_invalid', self::code($this->submit()));
    }

    public function test_un_slug_repetido_recibe_sufijo_numerico(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['slug' => 'thomas-reed-cocteles']);

        $allyId = $this->apply();

        $this->assertSame('thomas-reed-cocteles-2', DB::table('ally_profiles')->where('id', $allyId)->value('slug'));
    }

    public function test_un_correo_caido_no_impide_enviar_la_solicitud(): void
    {
        $this->accountNotifier->fail = true;

        $this->assertSame('ok', self::code($this->submit()));
        $this->assertTrue($this->logger->has('error', 'allyApplicationReceived'));
    }

    // ---- revisión de la solicitud ---------------------------------------------------------------

    /** @return Result<null> */
    private function review(string $allyId, ApplicationDecision $decision, ?string $note = null, ?Actor $actor = null): Result
    {
        return $this->service(ReviewAllyApplication::class)->execute(new ReviewAllyApplicationInput(
            allyId: $allyId,
            actor: $actor ?? $this->world->actors['admin'],
            decision: $decision,
            note: $note,
        ));
    }

    public function test_al_aprobar_el_usuario_pasa_a_ser_aliado_pero_no_aparece_en_el_catalogo_hasta_publicar_y_se_le_avisa(): void
    {
        $allyId = $this->apply();
        $this->assertSame('forbidden', self::code($this->review($allyId, ApplicationDecision::Approve, actor: $this->world->actors['diner'])));
        $this->assertSame('ok', self::code($this->review($allyId, ApplicationDecision::Approve)));

        $this->assertSame('ally', DB::table('users')->where('id', $this->world->otherDinerId)->value('role'));
        $profile = DB::table('ally_profiles')->where('id', $allyId)->first();
        $this->assertNotNull($profile);
        $this->assertSame('approved', $profile->status);
        $this->assertNotNull($profile->approved_at);
        $this->assertNull($profile->published_at);
        $this->assertCount(0, $this->mixologistSlugs());

        $notice = $this->accountNotifier->last('allyApplicationReviewed');
        $this->assertNotNull($notice);
        $this->assertTrue($notice['approved']);
        $this->assertSame('thomas.reed@example.test', $notice['to']->email);
        $this->assertSame(Locale::En, $notice['to']->locale);
        $this->assertSame('invalid_transition', self::code($this->review($allyId, ApplicationDecision::Approve)));
    }

    public function test_un_rechazo_exige_explicar_el_motivo_y_el_aliado_puede_corregir_y_volver_a_enviar(): void
    {
        $allyId = $this->apply();
        $this->assertSame('validation_failed', self::code($this->review($allyId, ApplicationDecision::Reject)));
        $this->assertSame('ok', self::code($this->review($allyId, ApplicationDecision::Reject, 'El comprobante de domicilio es ilegible')));

        $rejected = $this->admin()->listApplications([AllyStatus::Rejected])[0] ?? null;
        $this->assertSame('El comprobante de domicilio es ilegible', $rejected?->reviewNote);
        $this->assertSame('diner', DB::table('users')->where('id', $this->world->otherDinerId)->value('role'));

        $again = $this->submit(['displayName' => 'Thomas Reed Cocteles']);
        $this->assertSame($allyId, $again->value()); // mismo perfil, no uno nuevo
        $profile = DB::table('ally_profiles')->select(['status', 'review_note'])->where('id', $allyId)->first();
        $this->assertSame(['status' => 'pending', 'review_note' => null], (array) $profile);
        $this->assertSame(5, DB::table('ally_documents')->where('ally_id', $allyId)->count()); // se reemplazaron, no se acumularon
    }

    // ---- moderación de aliados ------------------------------------------------------------------

    public function test_primera_falta_por_contratar_fuera_de_la_plataforma_aviso_segunda_baja(): void
    {
        $warn = fn (string $reason, ?Actor $actor = null) => $this->service(RecordExternalContractingWarning::class)->execute(
            new RecordExternalContractingWarningInput($this->world->allyId, $actor ?? $this->world->actors['admin'], $reason),
        );

        $this->assertSame('forbidden', self::code($warn('x', $this->world->actors['ally'])));
        $this->assertSame('validation_failed', self::code($warn('o')));

        $first = $warn('Pidió al cliente pagarle directo por transferencia');
        $this->assertFalse($first->value()->removed);
        $this->assertSame(1, $first->value()->warnings);
        $this->assertContains('mariana-ortega', $this->catalogSlugs());

        $second = $warn('Reincidió con otro cliente');
        $this->assertTrue($second->value()->removed);
        $this->assertSame(2, $second->value()->warnings);
        $this->assertNotContains('mariana-ortega', $this->catalogSlugs());
        $row = DB::table('ally_profiles')->select(['status', 'published_at'])->where('id', $this->world->allyId)->first();
        $this->assertSame(['status' => 'removed', 'published_at' => null], (array) $row);

        $removedFlags = array_values(array_map(
            static fn (array $n): bool => $n['input']['removed'],
            array_filter($this->accountNotifier->sent, static fn (array $n): bool => $n['type'] === 'allyWarned'),
        ));
        $this->assertSame([false, true], $removedFlags);
        $this->assertSame(2, DB::table('audit_log')->whereIn('action', ['ally.warn', 'ally.remove'])->count());
        $row = array_values(array_filter(
            $this->admin()->listAllies(),
            fn (AllyAdminRow $a): bool => $a->allyId === $this->world->allyId,
        ))[0] ?? null;
        $this->assertSame(2, $row?->warnings);
        $this->assertSame(AllyStatus::Removed, $row?->status);
    }

    public function test_el_administrador_oculta_un_perfil_y_lo_vuelve_a_mostrar_sin_perder_su_publicacion(): void
    {
        $setVisible = fn (bool $visible, ?Actor $actor = null) => $this->service(SetAllyVisibility::class)->execute(
            new SetAllyVisibilityInput($this->world->allyId, $visible, $actor ?? $this->world->actors['admin']),
        );

        $this->assertSame('forbidden', self::code($setVisible(false, $this->world->actors['ally'])));
        $hidden = $setVisible(false);
        $this->assertSame('ok', self::code($hidden));
        $this->assertSame(AllyStatus::Hidden, $hidden->value()->status);
        $this->assertNotContains('mariana-ortega', $this->catalogSlugs());
        $this->assertSame('invalid_transition', self::code($setVisible(false)));

        $this->assertSame('ok', self::code($setVisible(true)));
        $this->assertContains('mariana-ortega', $this->catalogSlugs());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ally.hide')->count());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ally.unhide')->count());
    }

    public function test_un_aliado_oculto_o_sin_publicar_no_puede_recibir_solicitudes_de_reserva(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['published_at' => null]);

        $this->assertSame('ally_not_bookable', self::code($this->requestBooking()));
    }

    // ---- lecturas del panel de administración ---------------------------------------------------

    public function test_cuenta_lo_pendiente_reembolsos_reclamaciones_anomalias_y_liquidaciones_debidas(): void
    {
        $a = $this->submitAcceptAndPay(self::localAt(30));
        $b = $this->submitAcceptAndPay(self::localAt(31));
        $bookingA = $this->bookings()->findById($a['bookingId']);
        $this->assertNotNull($bookingA);

        // B se cancela con reembolso; A concluye y queda a la espera de liquidación.
        $this->cancelBooking($b['bookingId'], $this->world->actors['diner']);
        $this->clock->set(MexicoTime::addMinutes($bookingA->props->endsAt, 1));
        $this->completeFinishedBookings();

        // Un pago duplicado de A queda como anomalía.
        $this->gateway->givenPayment(externalReference: $a['folio'], providerPaymentId: 'MP-DUP', amount: Money::pesos(7800));
        $this->assertSame('flagged', $this->processPayment('MP-DUP'));

        $this->clock->set(MexicoTime::addHours($bookingA->props->endsAt, 49));
        $counts = $this->admin()->counts($this->clock->now(), 48);
        $this->assertSame(
            ['pendingApplications' => 0, 'pendingRefunds' => 1, 'openClaims' => 0, 'paymentAnomalies' => 1, 'duePayoutBookings' => 1],
            (array) $counts,
        );

        $refund = $this->admin()->listPendingRefunds()[0] ?? null;
        $this->assertSame($b['folio'], $refund?->folio);
        $this->assertSame('Valeria Moreno', $refund?->dinerName);
        $this->assertSame(750_000, $refund?->amount->cents);
        $anomaly = $this->admin()->listPaymentAnomalies()[0] ?? null;
        $this->assertSame($a['folio'], $anomaly?->folio);
        $this->assertSame(PaymentAnomaly::DuplicatePayment, $anomaly?->anomaly);
        $due = $this->admin()->listDuePayouts($this->clock->now(), 48)[0] ?? null;
        $this->assertSame('Mariana Ortega', $due?->allyName);
        $this->assertSame(639_600, $due?->gross->cents);
        $this->assertNotNull($due);
        $this->assertSame([$a['folio']], array_map(static fn ($x): string => $x->folio, $due->bookings));
        $this->assertSame([], $this->admin()->listClaims(ClaimStatus::Open));
    }

    public function test_lista_resenas_pagos_registrados_y_reservas_recientes(): void
    {
        $a = $this->submitAcceptAndPay();
        $booking = $this->bookings()->findById($a['bookingId']);
        $this->assertNotNull($booking);
        $this->clock->set(MexicoTime::addMinutes($booking->props->endsAt, 1));
        $this->completeFinishedBookings();
        $this->service(SubmitReview::class)->execute(new SubmitReviewInput($a['bookingId'], $this->world->actors['diner'], 4, 'Muy bien'));
        $this->clock->set(MexicoTime::addHours($booking->props->endsAt, 49));
        $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            allyId: $this->world->allyId,
            bookingIds: [$a['bookingId']],
            transferReference: 'SPEI-77',
            actor: $this->world->actors['admin'],
        ));

        $review = $this->admin()->listReviews(10)[0] ?? null;
        $this->assertSame('Mariana Ortega', $review?->allyName);
        $this->assertSame('Valeria Moreno', $review?->reviewerName);
        $this->assertSame(4, $review?->rating);
        $this->assertTrue($review?->visible);
        $payout = $this->admin()->listPayouts(10)[0] ?? null;
        $this->assertSame('SPEI-77', $payout?->transferReference);
        $this->assertSame([$a['folio']], $payout?->folios);
        $queries = $this->service(BookingQueries::class);
        $this->assertCount(1, $queries->listRecent(10));
        $this->assertCount(0, $queries->listRecent(10, BookingStatus::Cancelled));
    }
}
