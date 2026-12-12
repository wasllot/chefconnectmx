<?php

declare(strict_types=1);

namespace Tests\Integration\Risk;

use App\Application\Actor;
use App\Application\Ports\ClaimStatus;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Claims\GetClaim;
use App\Application\UseCases\Claims\GetClaimEvidence;
use App\Application\UseCases\Claims\ListClaims;
use App\Application\UseCases\Claims\OpenClaim;
use App\Application\UseCases\Claims\OpenClaimInput;
use App\Application\UseCases\Claims\ResolveClaim;
use App\Application\UseCases\Claims\ResolveClaimInput;
use App\Application\UseCases\Claims\RespondToClaim;
use App\Application\UseCases\Claims\RespondToClaimInput;
use App\Domain\Booking\ClaimOutcome;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;

/** Reclamaciones con evidencia, plazos para ambas partes y resultados tipificados (M-03). */
final class ClaimsWithEvidenceTest extends RiskTestCase
{
    /**
     * @param  list<UploadedFile>  $files
     * @return Result<string>
     */
    private function open(string $bookingId, array $files = [], ?Actor $actor = null, ClaimType $type = ClaimType::Noncompliance): Result
    {
        return $this->service(OpenClaim::class)->execute(new OpenClaimInput(
            bookingId: $bookingId,
            actor: $actor ?? $this->world->actors['diner'],
            type: $type,
            description: 'El chef llegó dos horas tarde y faltó el postre.',
            files: $files,
        ));
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return Result<null>
     */
    private function respond(string $claimId, ?Actor $actor = null, array $files = [], string $text = 'Llegué a tiempo; el comensal cambió la hora.'): Result
    {
        return $this->service(RespondToClaim::class)->execute(new RespondToClaimInput($claimId, $actor ?? $this->world->actors['ally'], $text, $files));
    }

    /** @return Result<null> */
    private function resolve(string $claimId, ClaimOutcome $outcome, ?Money $amount = null, ?Money $allyCharge = null): Result
    {
        return $this->service(ResolveClaim::class)->execute(new ResolveClaimInput(
            $claimId, $this->world->actors['admin'], 'Revisamos fotos y versiones de ambas partes.', $outcome, $amount, $allyCharge,
        ));
    }

    /** Reserva concluida, con una reclamación abierta 20 minutos después del servicio. @return array{bookingId: string, endsAt: \DateTimeImmutable, claimId: string} */
    private function claimed(): array
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));
        $claimId = $this->open($bookingId, [self::photo()])->unwrap();
        $this->completeFinishedBookings();

        return ['bookingId' => $bookingId, 'endsAt' => $endsAt, 'claimId' => $claimId];
    }

    public function test_el_comensal_adjunta_fotos_y_pdf_que_se_guardan_en_el_disco_privado(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));

        $claimId = $this->open($bookingId, [self::photo('cena.jpg'), self::pdf()])->unwrap();

        $rows = DB::table('claim_evidence')->where('claim_id', $claimId)->orderBy('file_name')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['cena.jpg', 'ticket.pdf'], $rows->pluck('file_name')->all());
        $this->assertSame(['image/jpeg', 'application/pdf'], $rows->pluck('content_type')->all());
        $this->assertSame(['diner', 'diner'], $rows->pluck('party')->all());
        foreach ($rows as $row) {
            $this->assertArrayHasKey((string) $row->storage_path, $this->evidence->files);
            $this->assertStringStartsWith("{$claimId}/diner-", (string) $row->storage_path);
        }
        $claim = DB::table('claims')->where('id', $claimId)->first();
        $this->assertCount(2, json_decode((string) $claim?->evidence_paths, true));
        // Plazo del aliado: 48 h desde que se abrió.
        $this->assertSame(MexicoTime::addHours($this->clock->now(), 48)->format('Y-m-d H:i:s.v'), (new \DateTimeImmutable((string) $claim?->ally_response_deadline))->format('Y-m-d H:i:s.v'));
        $this->assertSame(['claimId' => $claimId, 'type' => 'noncompliance', 'evidence' => 2], json_decode((string) DB::table('audit_log')->where('action', 'claim.open')->value('detail'), true));
    }

    public function test_rechaza_demasiados_archivos_tipos_no_permitidos_y_archivos_grandes_sin_guardar_nada(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));

        $tooMany = $this->open($bookingId, array_fill(0, 6, self::photo()));
        $this->assertSame('upload_invalid', self::code($tooMany));
        $this->assertSame(['maxFiles' => 5], $tooMany->error()->details);
        $this->assertSame('upload_invalid', self::code($this->open($bookingId, [new UploadedFile('virus.exe', 'image/jpeg', 'MZ'.str_repeat("\0", 32))])));
        $this->assertSame('upload_invalid', self::code($this->open($bookingId, [new UploadedFile('big.jpg', 'image/jpeg', "\xFF\xD8\xFF".str_repeat('x', 8 * 1024 * 1024))])));

        $this->assertSame(0, DB::table('claims')->count());
        $this->assertSame([], $this->evidence->files);
    }

    public function test_si_la_reclamacion_no_procede_no_se_guardan_archivos_y_si_falla_el_disco_responde_upload_failed(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();

        // Antes del servicio: la ventana no está abierta.
        $this->assertSame('claim_window_closed', self::code($this->open($bookingId, [self::photo()])));
        $this->assertSame('forbidden', self::code($this->open($bookingId, [self::photo()], $this->world->actors['otherDiner'])));
        $this->assertSame([], $this->evidence->files);

        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));
        $this->evidence->fail = true;
        $this->assertSame('upload_failed', self::code($this->open($bookingId, [self::photo()])));
        $this->assertSame(0, DB::table('claims')->count());
    }

    public function test_el_aliado_responde_una_vez_dentro_del_plazo_con_su_evidencia(): void
    {
        ['claimId' => $claimId] = $this->claimed();

        $this->assertSame('forbidden', self::code($this->respond($claimId, $this->world->actors['otherAlly'])));
        $this->assertSame('forbidden', self::code($this->respond($claimId, $this->world->actors['diner'])));
        $this->assertSame('validation_failed', self::code($this->respond($claimId, text: 'corto')));
        $this->assertSame('not_found', self::code($this->respond('00000000-0000-4000-8000-0000000000dd')));

        $this->assertSame('ok', self::code($this->respond($claimId, files: [self::photo('llegada.jpg')])));
        $this->assertSame('claim_response_closed', self::code($this->respond($claimId)));

        $claim = $this->service(GetClaim::class)->execute($this->world->actors['admin'], $claimId)->unwrap();
        $this->assertSame('Llegué a tiempo; el comensal cambió la hora.', $claim->allyResponse);
        $this->assertNotNull($claim->allyRespondedAt);
        $this->assertSame(['diner', 'ally'], array_map(static fn ($e): string => $e->party->value, $claim->evidence));
        $this->assertSame(ClaimStatus::Open, $claim->status, 'responder no cierra la reclamación');
        $this->assertSame(['folio' => DB::table('bookings')->value('folio'), 'allyName' => 'Mariana Ortega'], $this->riskNotifier->last('claimAnswered'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'claim.respond')->count());
    }

    public function test_pasado_el_plazo_el_aliado_ya_no_puede_responder(): void
    {
        ['claimId' => $claimId] = $this->claimed();
        $this->clock->advanceHours(48.1);

        $this->assertSame('claim_response_closed', self::code($this->respond($claimId)));
    }

    public function test_el_pago_queda_en_pausa_con_la_reclamacion_abierta_y_un_reembolso_parcial_con_descuento_sale_del_siguiente_pago(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt, 'claimId' => $claimId] = $this->claimed();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $this->assertSame('payout_not_due', self::code($this->registerPayout([$bookingId])));

        $this->assertSame('ok', self::code($this->resolve($claimId, ClaimOutcome::PartialRefund, Money::pesos(1500), Money::pesos(1000))));

        $claim = DB::table('claims')->where('id', $claimId)->first();
        $this->assertSame('resolved', $claim?->status);
        $this->assertSame('partial_refund', $claim?->outcome);
        $this->assertSame(150_000, (int) $claim?->refund_cents);
        $this->assertSame(100_000, (int) $claim?->ally_charge_cents);
        $refund = DB::table('refunds')->where('id', $claim?->refund_id)->first();
        $this->assertSame('pending', $refund?->status);
        $this->assertSame(150_000, (int) $refund?->amount_cents);
        $this->assertSame(100_000, (int) $refund?->ally_charge_cents);
        $this->assertSame("claim:{$claimId}", $refund?->reason);
        $this->assertContains('claimResolved', $this->accountNotifier->types());

        // Con la reclamación resuelta el pago procede y el descuento sale de él: $6,396 − $1,000.
        $payout = $this->registerPayout([$bookingId])->unwrap();
        $this->assertSame(639_600, $payout->gross->cents);
        $this->assertSame(100_000, $payout->deductions->cents);
        $this->assertSame(539_600, $payout->net->cents);
    }

    public function test_reembolso_total_devuelve_lo_que_queda_del_pago(): void
    {
        ['claimId' => $claimId] = $this->claimed();

        $this->assertSame('ok', self::code($this->resolve($claimId, ClaimOutcome::FullRefund)));

        $claim = DB::table('claims')->where('id', $claimId)->first();
        $this->assertSame(780_000, (int) $claim?->refund_cents);
        $this->assertSame(0, (int) $claim?->ally_charge_cents);
        $this->assertSame(780_000, (int) DB::table('refunds')->where('id', $claim?->refund_id)->value('amount_cents'));
    }

    public function test_credito_y_sin_cambio_no_crean_reembolsos(): void
    {
        ['claimId' => $first] = $this->claimed();
        $this->assertSame('claim_resolution_invalid', self::code($this->resolve($first, ClaimOutcome::Credit, Money::pesos(500), Money::pesos(100))));
        $this->assertSame('ok', self::code($this->resolve($first, ClaimOutcome::Credit, Money::pesos(500))));
        $this->assertSame(50_000, (int) DB::table('claims')->where('id', $first)->value('credit_cents'));

        ['claimId' => $second] = $this->claimedAgain();
        $this->assertSame('claim_resolution_invalid', self::code($this->resolve($second, ClaimOutcome::NoChange, Money::pesos(1))));
        $this->assertSame('ok', self::code($this->resolve($second, ClaimOutcome::NoChange)));
        $this->assertSame('no_change', DB::table('claims')->where('id', $second)->value('outcome'));
        $this->assertSame(0, DB::table('refunds')->count());
    }

    public function test_los_montos_no_pueden_exceder_lo_reembolsable_ni_el_pago_del_aliado(): void
    {
        ['claimId' => $claimId] = $this->claimed();

        $this->assertSame('claim_resolution_invalid', self::code($this->resolve($claimId, ClaimOutcome::PartialRefund)));
        $this->assertSame('claim_resolution_invalid', self::code($this->resolve($claimId, ClaimOutcome::PartialRefund, Money::pesos(7800.01))));
        // El cargo no puede pasar del reembolso…
        $this->assertSame('claim_resolution_invalid', self::code($this->resolve($claimId, ClaimOutcome::PartialRefund, Money::pesos(1000), Money::pesos(1000.01))));
        // …ni del pago del aliado ($6,396).
        $excess = $this->resolve($claimId, ClaimOutcome::FullRefund, null, Money::pesos(6396.01));
        $this->assertSame('claim_resolution_invalid', self::code($excess));
        $this->assertSame(['maxCents' => 639_600], $excess->error()->details);
        $this->assertSame(0, DB::table('refunds')->count());
        $this->assertSame('open', DB::table('claims')->where('id', $claimId)->value('status'));
    }

    public function test_cada_parte_ve_solo_sus_reclamaciones_y_su_evidencia(): void
    {
        ['claimId' => $claimId, 'bookingId' => $bookingId] = $this->claimed();
        $list = $this->service(ListClaims::class);
        $get = $this->service(GetClaim::class);
        $download = $this->service(GetClaimEvidence::class);
        $actors = $this->world->actors;

        $this->assertCount(1, $list->execute($actors['diner'])->unwrap());
        $this->assertCount(1, $list->execute($actors['ally'])->unwrap());
        $this->assertCount(1, $list->execute($actors['admin'], ClaimStatus::Open, $bookingId)->unwrap());
        $this->assertSame([], $list->execute($actors['otherDiner'])->unwrap());
        $this->assertSame([], $list->execute($actors['otherAlly'])->unwrap());
        $this->assertSame([], $list->execute($actors['admin'], ClaimStatus::Resolved)->unwrap());

        $this->assertSame('ok', self::code($get->execute($actors['ally'], $claimId)));
        $this->assertSame('not_found', self::code($get->execute($actors['otherDiner'], $claimId)));

        $evidenceId = (string) DB::table('claim_evidence')->value('id');
        $file = $download->execute($actors['ally'], $evidenceId)->unwrap();
        $this->assertSame('image/jpeg', $file->contentType);
        $this->assertSame('foto.jpg', $file->fileName);
        $this->assertStringStartsWith("\xFF\xD8\xFF", $file->data);
        $this->assertSame('not_found', self::code($download->execute($actors['otherAlly'], $evidenceId)));
        $this->assertTrue($this->logger->has('info', 'Evidencia de reclamación abierta'));
    }

    /** Segunda reserva concluida (otro día) con su reclamación. @return array{bookingId: string, endsAt: \DateTimeImmutable, claimId: string} */
    private function claimedAgain(): array
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking(self::localAt(33));
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));
        $claimId = $this->open($bookingId, [self::photo()])->unwrap();

        return ['bookingId' => $bookingId, 'endsAt' => $endsAt, 'claimId' => $claimId];
    }
}
