<?php

declare(strict_types=1);

namespace Tests\Integration\Risk;

use App\Application\Errors\PaymentGatewayError;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Risk\DisputeFilters;
use App\Application\UseCases\Disputes\ChangeDisputeStatus;
use App\Application\UseCases\Disputes\ChangeDisputeStatusInput;
use App\Application\UseCases\Disputes\ChargebackOutcome;
use App\Application\UseCases\Disputes\GetDispute;
use App\Application\UseCases\Disputes\ListDisputes;
use App\Application\UseCases\Disputes\ProcessChargebackWebhook;
use App\Domain\Risk\DisputeStatus;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use Illuminate\Support\Facades\DB;
use Tests\Integration\Risk\Support\FakeChargebackGateway;
use Tests\Support\Fakes\FakeWebhookVerifier;

/** Contracargos de Mercado Pago (M-04): aviso, retención del pago al aliado, plazos en días corridos y paquete de evidencia. */
final class DisputesTest extends RiskTestCase
{
    private function process(string $chargebackId, string $signature = FakeWebhookVerifier::VALID_SIGNATURE): string
    {
        $result = $this->service(ProcessChargebackWebhook::class)->execute(FakeChargebackGateway::webhookFor($chargebackId, $signature));

        return $result->isOk() ? $result->value()->value : $result->error()->errorCode->value;
    }

    /** Reserva concluida con su pago aprobado (`MP-<folio>`). @return array{bookingId: string, folio: string, endsAt: \DateTimeImmutable} */
    private function disputable(): array
    {
        return $this->completedBooking();
    }

    public function test_un_contracargo_abre_la_disputa_con_plazo_de_10_dias_corridos_retiene_el_pago_y_avisa(): void
    {
        ['bookingId' => $bookingId, 'folio' => $folio, 'endsAt' => $endsAt] = $this->disputable();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $this->chargebacks->givenChargeback('CB-1', ["MP-{$folio}"], Money::pesos(7800));

        $this->assertSame('opened', $this->process('CB-1'));

        $dispute = DB::table('disputes')->sole();
        $this->assertSame($bookingId, $dispute->booking_id);
        $this->assertSame('open', $dispute->status);
        $this->assertSame(780_000, (int) $dispute->amount_cents);
        $this->assertSame(MexicoTime::addDays($this->clock->now(), 10)->format('Y-m-d H:i:s.v'), (new \DateTimeImmutable((string) $dispute->deadline_at))->format('Y-m-d H:i:s.v'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'dispute.open')->where('entity_id', $folio)->count());

        // El pago al aliado de esa reserva queda retenido y no aparece entre lo que procede.
        $held = $this->registerPayout([$bookingId]);
        $this->assertSame('payout_on_hold', self::code($held));
        $this->assertSame(['reason' => 'dispute', 'folio' => $folio], $held->error()->details);
        $this->assertSame([], $this->admin()->listDuePayouts($this->clock->now(), 48));

        $notice = $this->riskNotifier->last('disputeOpened');
        $this->assertSame($folio, $notice['folio'] ?? null);
        $this->assertSame('mariana.ortega@example.test', $notice['ally']->email ?? null);
    }

    public function test_un_plazo_menor_de_la_pasarela_manda_y_el_evento_repetido_se_aplica_una_vez(): void
    {
        ['folio' => $folio] = $this->disputable();
        $deadline = MexicoTime::addDays($this->clock->now(), 7);
        $this->chargebacks->givenChargeback('CB-2', ["MP-{$folio}"], Money::pesos(7800), $deadline);

        $this->assertSame('opened', $this->process('CB-2'));
        $this->assertSame('duplicate', $this->process('CB-2'));
        $this->assertSame($deadline->format('Y-m-d H:i:s.v'), (new \DateTimeImmutable((string) DB::table('disputes')->value('deadline_at')))->format('Y-m-d H:i:s.v'));

        // Un cambio de estado en la pasarela es otro evento: actualiza el contracargo, no abre otro.
        $this->chargebacks->givenChargeback('CB-2', ["MP-{$folio}"], Money::pesos(7800), $deadline, 'review_pending');
        $this->assertSame('updated', $this->process('CB-2'));
        $this->assertSame(1, DB::table('disputes')->count());
        $this->assertSame('review_pending', DB::table('disputes')->value('provider_status'));
    }

    public function test_un_contracargo_de_un_pago_desconocido_se_registra_como_anomalia(): void
    {
        $this->chargebacks->givenChargeback('CB-X', ['MP-NO-EXISTE'], Money::pesos(1200));

        $this->assertSame('unmatched', $this->process('CB-X'));

        $dispute = DB::table('disputes')->sole();
        $this->assertNull($dispute->booking_id);
        $this->assertSame('MP-NO-EXISTE', $dispute->provider_payment_id);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'dispute.unmatched')->count());
        $this->assertTrue($this->logger->has('error', 'Contracargo sobre un pago desconocido'));
        $notice = $this->riskNotifier->last('disputeOpened');
        $this->assertNotNull($notice, 'el equipo debe enterarse aunque no haya reserva');
        $this->assertNull($notice['folio']);
        $this->assertNull($notice['ally']);
    }

    public function test_firma_invalida_notificacion_ajena_y_pasarela_caida(): void
    {
        $this->assertSame('invalid_webhook_signature', $this->process('CB-1', 'falsa'));
        $this->assertSame(0, DB::table('disputes')->count());

        $paymentWebhook = $this->service(ProcessChargebackWebhook::class);
        $this->assertFalse($paymentWebhook->handles(FakeWebhookVerifier::webhookFor('MP-1')));
        $this->assertSame(ChargebackOutcome::Ignored, $paymentWebhook->execute(FakeWebhookVerifier::webhookFor('MP-1'))->unwrap());

        $this->chargebacks->down = true;
        $this->expectException(PaymentGatewayError::class);
        $this->process('CB-1');
    }

    public function test_el_administrador_registra_el_envio_de_evidencia_y_la_resolucion_que_libera_el_pago(): void
    {
        ['bookingId' => $bookingId, 'folio' => $folio, 'endsAt' => $endsAt] = $this->disputable();
        $this->chargebacks->givenChargeback('CB-3', ["MP-{$folio}"], Money::pesos(7800));
        $this->process('CB-3');
        $id = (string) DB::table('disputes')->value('id');
        $change = fn (DisputeStatus $status, string $note = '', string $who = 'admin') => $this->service(ChangeDisputeStatus::class)->execute(
            new ChangeDisputeStatusInput($id, $this->world->actors[$who], $status, $note),
        );

        $this->assertSame('forbidden', self::code($change(DisputeStatus::Submitted, who: 'ally')));
        $this->assertSame('ok', self::code($change(DisputeStatus::Submitted)));
        $this->assertSame('invalid_transition', self::code($change(DisputeStatus::Submitted)));
        $this->assertSame('validation_failed', self::code($change(DisputeStatus::Won)));
        $this->assertSame('ok', self::code($change(DisputeStatus::Won, 'Mercado Pago falló a nuestro favor')));
        $this->assertSame('invalid_transition', self::code($change(DisputeStatus::Lost, 'Otra vez')));

        $row = DB::table('disputes')->sole();
        $this->assertSame('won', $row->status);
        $this->assertNotNull($row->submitted_at);
        $this->assertNotNull($row->resolved_at);
        $this->assertSame('Mercado Pago falló a nuestro favor', $row->resolution);
        $this->assertSame(['dispute.submitted', 'dispute.won'], DB::table('audit_log')->where('entity', 'dispute')->orderBy('id')->pluck('action')->all());

        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $this->assertSame('ok', self::code($this->registerPayout([$bookingId])));
    }

    public function test_la_tabla_ordena_por_urgencia_filtra_por_plazo_y_resume(): void
    {
        ['folio' => $first] = $this->disputable();
        ['folio' => $second] = $this->paidBooking(self::localAt(33));
        $this->chargebacks->givenChargeback('CB-A', ["MP-{$first}"], Money::pesos(7800), MexicoTime::addDays($this->clock->now(), 2));
        $this->chargebacks->givenChargeback('CB-B', ["MP-{$second}"], Money::pesos(7800));
        $this->process('CB-A');
        $this->process('CB-B');
        $list = fn (DisputeFilters $filters) => $this->service(ListDisputes::class)->execute($this->world->actors['admin'], $filters, new PageRequest)->unwrap();

        $all = $list(new DisputeFilters);
        $this->assertSame(['CB-A', 'CB-B'], array_map(static fn ($row): string => $row->providerDisputeId, $all->page->items));
        $this->assertSame(2, $all->summary->active);
        $this->assertSame(1, $all->summary->dueSoon);
        $this->assertSame(1_560_000, $all->summary->activeAmount->cents);
        $this->assertSame(['CB-A'], array_map(static fn ($row): string => $row->providerDisputeId, $list(new DisputeFilters(due: 'soon'))->page->items));

        $this->clock->advanceHours(49);
        $this->assertSame(['CB-A'], array_map(static fn ($row): string => $row->providerDisputeId, $list(new DisputeFilters(due: 'overdue'))->page->items));
        $this->assertSame('forbidden', self::code($this->service(ListDisputes::class)->execute($this->world->actors['ally'], new DisputeFilters, new PageRequest)));
    }

    public function test_el_paquete_de_evidencia_trae_terminos_pago_servicio_y_historial(): void
    {
        ['folio' => $folio] = $this->disputable();
        $this->chargebacks->givenChargeback('CB-4', ["MP-{$folio}"], Money::pesos(7800));
        $this->process('CB-4');
        $id = (string) DB::table('disputes')->value('id');

        $evidence = $this->service(GetDispute::class)->evidence($this->world->actors['admin'], $id)->unwrap();

        $booking = $evidence->booking;
        $this->assertNotNull($booking);
        $this->assertSame($folio, $booking->folio);
        $this->assertSame('terms-test', DB::table('users')->where('id', $this->world->dinerId)->value('terms_version'));
        $this->assertNotSame('', $booking->termsVersion);
        $this->assertNotNull($booking->acceptedAt);
        $this->assertNotNull($booking->paidAt);
        $this->assertSame('Valeria Moreno', $booking->dinerName);
        $kinds = array_map(static fn ($event): string => $event->kind, $evidence->events);
        $this->assertContains('payment', $kinds);
        $this->assertContains('audit', $kinds);
        $this->assertSame('not_found', self::code($this->service(GetDispute::class)->evidence($this->world->actors['admin'], '00000000-0000-4000-8000-0000000000dd')));
        $this->assertSame('forbidden', self::code($this->service(GetDispute::class)->evidence($this->world->actors['diner'], $id)));
    }
}
