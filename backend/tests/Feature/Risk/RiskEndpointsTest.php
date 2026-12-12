<?php

declare(strict_types=1);

namespace Tests\Feature\Risk;

use App\Application\Ports\EmailMessage;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Infrastructure\Mail\EmailDeliveryStore;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Integration\Risk\RiskTestCase;
use Tests\Integration\Risk\Support\FakeChargebackGateway;
use Tests\Support\Fakes\FakeWebhookVerifier;

/** API de dinero y riesgo (F5, docs/API-F5-DINERO.md) de punta a punta: MySQL real, Sanctum y los dobles de lo externo. */
final class RiskEndpointsTest extends RiskTestCase
{
    private const API = '/api/v1';

    private const JPEG = "\xFF\xD8\xFF\xE0 foto del platillo";

    private function as(string $who): static
    {
        $this->app['auth']->forgetGuards();
        $user = User::query()->find($this->world->actors[$who]->userId);
        $this->assertInstanceOf(User::class, $user);
        Sanctum::actingAs($user);

        return $this;
    }

    /** @param  TestResponse<Response>  $response */
    private function assertApiError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('error.code', $code);
    }

    /** Reclamación con una foto, abierta por HTTP (multipart) 20 minutos después del servicio. @return array{claimId: string, folio: string, bookingId: string, endsAt: \DateTimeImmutable} */
    private function claimViaHttp(): array
    {
        ['bookingId' => $bookingId, 'folio' => $folio, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));
        $response = $this->as('diner')->post(self::API."/bookings/{$folio}/claims", [
            'type' => 'noncompliance',
            'description' => 'El chef llegó dos horas tarde y faltó el postre.',
            'evidence' => [UploadedFile::fake()->createWithContent('cena.jpg', self::JPEG)],
        ], ['Accept' => 'application/json']);
        $response->assertCreated();

        return ['claimId' => (string) $response->json('data.claimId'), 'folio' => $folio, 'bookingId' => $bookingId, 'endsAt' => $endsAt];
    }

    public function test_reclamacion_con_foto_respuesta_del_aliado_descarga_y_resolucion_como_reembolso_parcial(): void
    {
        ['claimId' => $claimId, 'folio' => $folio] = $this->claimViaHttp();

        $mine = $this->as('diner')->getJson(self::API.'/claims')->assertOk()->json('data');
        $this->assertCount(1, $mine);
        $this->assertSame($folio, $mine[0]['folio']);
        $this->assertSame([
            'id', 'bookingId', 'folio', 'type', 'status', 'description', 'openedByName', 'allyId', 'allyName', 'createdAt', 'allyResponseDeadline',
            'allyResponse', 'allyRespondedAt', 'evidence', 'resolution', 'outcome', 'refundAmount', 'creditAmount', 'allyCharge', 'refundId',
            'resolvedAt', 'resolvedByName', 'paidTotal', 'allyPayout', 'refundable',
        ], array_keys($mine[0]));
        $this->assertSame(['diner', 'cena.jpg', 'image/jpeg'], [$mine[0]['evidence'][0]['party'], $mine[0]['evidence'][0]['fileName'], $mine[0]['evidence'][0]['contentType']]);
        $this->assertSame(780_000, $mine[0]['refundable']);
        $this->assertSame([], $this->as('otherDiner')->getJson(self::API.'/claims')->assertOk()->json('data'));
        $this->assertApiError($this->as('otherAlly')->getJson(self::API."/claims/{$claimId}"), 404, 'not_found');

        // El aliado descarga la evidencia del comensal y responde con la suya.
        $evidenceId = $mine[0]['evidence'][0]['id'];
        $file = $this->as('ally')->get(self::API."/claims/evidence/{$evidenceId}", ['Accept' => 'application/json']);
        $file->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(self::JPEG, $file->getContent());
        $this->assertStringContainsString('cena.jpg', (string) $file->headers->get('Content-Disposition'));
        $this->assertSame(404, $this->as('otherDiner')->get(self::API."/claims/evidence/{$evidenceId}", ['Accept' => 'application/json'])->status());

        $this->as('ally')->post(self::API."/claims/{$claimId}/response", [
            'response' => 'Llegué a tiempo; adjunto la foto de mi llegada con hora.',
            'evidence' => [UploadedFile::fake()->createWithContent('llegada.jpg', self::JPEG)],
        ], ['Accept' => 'application/json'])->assertOk()->assertExactJson(['data' => null]);
        $this->assertApiError($this->as('ally')->postJson(self::API."/claims/{$claimId}/response", ['response' => 'Otra versión distinta']), 422, 'claim_response_closed');

        // El administrador resuelve con reembolso parcial y descuento al aliado.
        $this->assertApiError($this->as('admin')->postJson(self::API."/admin/claims/{$claimId}/resolve", [
            'resolution' => 'Llegó tarde', 'outcome' => 'partial_refund', 'amount' => 900_000,
        ]), 422, 'claim_resolution_invalid');
        $this->as('admin')->postJson(self::API."/admin/claims/{$claimId}/resolve", [
            'resolution' => 'Llegó tarde según ambas fotos', 'outcome' => 'partial_refund', 'amount' => 150_000, 'allyCharge' => 100_000,
        ])->assertOk();

        $claim = $this->as('admin')->getJson(self::API."/claims/{$claimId}")->assertOk()->json('data');
        $this->assertSame(['resolved', 'partial_refund', 150_000, 100_000], [$claim['status'], $claim['outcome'], $claim['refundAmount'], $claim['allyCharge']]);
        $this->assertSame(630_000, $claim['refundable']);
        $this->assertSame(['diner', 'ally'], array_column($claim['evidence'], 'party'));
        $this->assertSame('pending', DB::table('refunds')->where('id', $claim['refundId'])->value('status'));
    }

    public function test_una_parte_rota_o_un_archivo_no_permitido_es_upload_invalid(): void
    {
        ['folio' => $folio, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));

        $this->assertApiError($this->as('diner')->post(self::API."/bookings/{$folio}/claims", [
            'type' => 'noncompliance',
            'description' => 'El chef nunca llegó al evento acordado.',
            'evidence' => [UploadedFile::fake()->createWithContent('virus.exe', 'MZ no soy imagen')],
        ], ['Accept' => 'application/json']), 422, 'upload_invalid');
        $this->assertSame(0, DB::table('claims')->count());
    }

    public function test_contracargo_por_el_webhook_retiene_el_pago_y_el_paquete_de_evidencia_se_descarga_en_html(): void
    {
        ['bookingId' => $bookingId, 'folio' => $folio, 'endsAt' => $endsAt] = $this->completedBooking();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $this->chargebacks->givenChargeback('CB-9', ["MP-{$folio}"], Money::pesos(7800));

        $this->postJson(self::API.'/webhooks/mercadopago?type=topic_chargebacks_wh&data.id=CB-9', ['type' => 'topic_chargebacks_wh', 'data' => ['id' => 'CB-9']], ['x-signature' => FakeWebhookVerifier::VALID_SIGNATURE])
            ->assertOk()->assertExactJson(['data' => ['outcome' => 'opened']]);
        $this->postJson(self::API.'/webhooks/mercadopago?type=topic_chargebacks_wh&data.id=CB-9', [], ['x-signature' => 'falsa'])
            ->assertStatus(401);

        $this->assertApiError($this->as('admin')->postJson(self::API.'/admin/payouts', [
            'allyId' => $this->world->allyId, 'bookingIds' => [$bookingId], 'transferReference' => 'SPEI-1',
        ]), 422, 'payout_on_hold');

        $list = $this->as('admin')->getJson(self::API.'/admin/disputes?status=open&due=')->assertOk()->json('data');
        $this->assertSame(1, $list['total']);
        $this->assertSame(['active' => 1, 'overdue' => 0, 'dueSoon' => 0, 'activeAmount' => 780_000], $list['summary']);
        $dispute = $list['items'][0];
        $this->assertSame([$folio, 'open', 780_000, false], [$dispute['folio'], $dispute['status'], $dispute['amount'], $dispute['allyPaid']]);
        $this->assertApiError($this->as('ally')->getJson(self::API.'/admin/disputes'), 403, 'forbidden');
        $this->assertApiError($this->as('admin')->getJson(self::API.'/admin/disputes?status=abierta'), 422, 'validation_failed');

        $html = $this->as('admin')->get(self::API."/admin/disputes/{$dispute['id']}/evidence", ['Accept' => 'application/json']);
        $html->assertOk();
        $this->assertStringStartsWith('text/html', (string) $html->headers->get('Content-Type'));
        $this->assertStringContainsString("evidencia-{$folio}.html", (string) $html->headers->get('Content-Disposition'));
        $body = (string) $html->getContent();
        $this->assertStringContainsString('Términos y Condiciones aceptados', $body);
        $this->assertStringContainsString($folio, $body);
        $this->assertStringContainsString('Check-in del aliado', $body);

        $this->as('admin')->postJson(self::API."/admin/disputes/{$dispute['id']}/status", ['status' => 'lost', 'note' => 'El banco falló a favor del tarjetahabiente'])->assertOk();
        $this->assertSame('lost', $this->as('admin')->getJson(self::API."/admin/disputes/{$dispute['id']}")->json('data.status'));
        $this->assertApiError($this->as('admin')->postJson(self::API."/admin/disputes/{$dispute['id']}/status", ['status' => 'open']), 422, 'validation_failed');
    }

    public function test_cambio_de_clabe_retiene_los_pagos_y_aparece_en_liquidaciones_y_en_el_panel_del_aliado(): void
    {
        $this->as('ally')->putJson(self::API.'/ally/payout-account', ['clabe' => self::CLABE])->assertOk();
        $this->assertSame('clear', $this->as('ally')->getJson(self::API.'/ally/payout-status')->json('data.status'));

        $this->as('ally')->putJson(self::API.'/ally/payout-account', ['clabe' => self::OTHER_CLABE])->assertOk()->assertExactJson(['data' => null]);

        $status = $this->as('ally')->getJson(self::API.'/ally/payout-status')->assertOk()->json('data');
        $this->assertSame(['held', 'clabe_change', '7899', 1], [$status['status'], $status['reason'], $status['clabeLast4'], $status['changesInWindow']]);
        $this->assertSame(MexicoTime::addHours($this->clock->now(), 72)->format('Y-m-d\TH:i:s.v\Z'), $status['heldUntil']);
        $this->assertSame('held', $this->as('admin')->getJson(self::API.'/ally/payout-status?allyId='.$this->world->allyId)->json('data.status'));
        $this->assertApiError($this->as('ally')->getJson(self::API.'/ally/payout-status?allyId='.$this->world->otherAllyId), 403, 'forbidden');

        $holds = $this->as('admin')->getJson(self::API.'/admin/payout-holds')->assertOk()->json('data');
        $this->assertCount(1, $holds);
        $this->assertSame([$this->world->allyId, 'held'], [$holds[0]['allyId'], $holds[0]['status']]);
        $this->as('admin')->postJson(self::API."/admin/payout-holds/{$holds[0]['holdId']}/release", ['note' => 'Confirmado con la aliada'])->assertOk();
        $this->assertSame([], $this->as('admin')->getJson(self::API.'/admin/payout-holds')->json('data'));
    }

    public function test_lista_de_bloqueo_de_clabes(): void
    {
        $created = $this->as('admin')->postJson(self::API.'/admin/clabe-blocklist', ['clabe' => self::OTHER_CLABE, 'reason' => 'Fraude reportado'])->assertCreated();
        $id = (string) $created->json('data.id');
        $this->assertApiError($this->as('admin')->postJson(self::API.'/admin/clabe-blocklist', ['clabe' => '123', 'reason' => 'x']), 422, 'invalid_clabe');
        $this->assertApiError($this->as('ally')->getJson(self::API.'/admin/clabe-blocklist'), 403, 'forbidden');

        $entries = $this->as('admin')->getJson(self::API.'/admin/clabe-blocklist')->assertOk()->json('data');
        $this->assertSame([['id' => $id, 'bankCode' => '012', 'last4' => '7899', 'reason' => 'Fraude reportado', 'createdAt' => '2027-01-10T18:00:00.000Z', 'createdByName' => 'Equipo ChefConnect']], $entries);
        $this->assertApiError($this->as('ally')->putJson(self::API.'/ally/payout-account', ['clabe' => self::OTHER_CLABE]), 422, 'clabe_blocked');

        $this->as('admin')->deleteJson(self::API."/admin/clabe-blocklist/{$id}")->assertOk();
        $this->as('ally')->putJson(self::API.'/ally/payout-account', ['clabe' => self::OTHER_CLABE])->assertOk();
    }

    public function test_correos_lista_detalle_y_reenvio_de_un_fallido(): void
    {
        Mail::extend('failing', static fn (): AbstractTransport => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Connection refused');
            }

            public function __toString(): string
            {
                return 'failing://';
            }
        });
        config(['queue.default' => 'sync', 'chefconnect.mail.max_attempts' => 1, 'mail.mailers.failing' => ['transport' => 'failing'], 'mail.default' => 'failing']);
        $this->app->forgetInstance(EmailDeliveryStore::class);
        $id = $this->app->make(EmailDeliveryStore::class)->enqueue(new EmailMessage('valeria@example.test', 'Reserva confirmada CCMX-1', 'texto', '<p>html</p>'), 'booking.paymentConfirmed');

        $list = $this->as('admin')->getJson(self::API.'/admin/emails?status=failed')->assertOk()->json('data');
        $this->assertSame(1, $list['total']);
        $this->assertSame(['booking.paymentConfirmed'], $list['kinds']);
        $this->assertSame(['pending' => 0, 'sent' => 0, 'failed' => 1], $list['counts']);
        $this->assertSame(['id', 'kind', 'to', 'subject', 'status', 'attempts', 'lastError', 'nextAttemptAt', 'sentAt', 'createdAt'], array_keys($list['items'][0]));
        $this->assertSame('Connection refused', $list['items'][0]['lastError']);

        $detail = $this->as('admin')->getJson(self::API."/admin/emails/{$id}")->assertOk()->json('data');
        $this->assertSame(['texto', '<p>html</p>'], [$detail['text'], $detail['html']]);
        $this->assertApiError($this->as('ally')->getJson(self::API.'/admin/emails'), 403, 'forbidden');
        $this->assertApiError($this->as('admin')->getJson(self::API.'/admin/emails?status=enviado'), 422, 'validation_failed');

        config(['mail.default' => 'array']);
        $this->as('admin')->postJson(self::API."/admin/emails/{$id}/resend")->assertOk();
        $this->assertSame('sent', $this->as('admin')->getJson(self::API."/admin/emails/{$id}")->json('data.status'));
        $this->assertApiError($this->as('admin')->postJson(self::API."/admin/emails/{$id}/resend"), 422, 'invalid_transition');
    }

    public function test_herramientas_de_desarrollo_solo_existen_en_desarrollo(): void
    {
        $this->postJson(self::API.'/dev/checkout/CCMX-X/chargeback')->assertNotFound();
        $this->getJson(self::API.'/dev/mail/outage')->assertNotFound();

        $this->app->detectEnvironment(static fn (): string => 'local');
        config(['chefconnect.dev_tools' => true, 'chefconnect.payments.driver' => 'simulated']);
        $this->getJson(self::API.'/dev/mail/outage')->assertOk()->assertExactJson(['data' => ['down' => false]]);
        $this->putJson(self::API.'/dev/mail/outage', ['down' => true])->assertOk()->assertExactJson(['data' => ['down' => true]]);
        $this->putJson(self::API.'/dev/mail/outage', ['down' => false])->assertOk()->assertExactJson(['data' => ['down' => false]]);
        $this->assertApiError($this->postJson(self::API.'/dev/checkout/CCMX-NOEXISTE/chargeback'), 404, 'not_found');
    }

    public function test_sin_sesion_nada_responde(): void
    {
        foreach (['/claims', '/admin/disputes', '/admin/emails', '/admin/payout-holds', '/admin/clabe-blocklist', '/ally/payout-status'] as $path) {
            $this->getJson(self::API.$path)->assertUnauthorized();
        }
        // El webhook de contracargo es público pero exige firma.
        $this->postJson(self::API.'/webhooks/mercadopago?type=chargebacks&data.id=CB-1', [], ['x-signature' => 'x'])->assertStatus(401);
        $this->assertSame(FakeChargebackGateway::class, $this->chargebacks::class);
    }
}
