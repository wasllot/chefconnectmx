<?php

declare(strict_types=1);

namespace Tests\Integration\Risk;

use App\Application\Actor;
use App\Application\Ports\EmailMessage;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Risk\EmailDeliveryStatus;
use App\Application\ReadModels\Risk\EmailFilters;
use App\Application\UseCases\Support\EmailDeliveries;
use App\Infrastructure\Mail\EmailDeliveryStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\IntegrationTestCase;
use Tests\Support\World;

/** Pantalla «Correos» (M-07): la bandeja de salida con filtros, el detalle y «Reenviar» para los fallidos. */
final class EmailDeliveriesTest extends IntegrationTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        config(['queue.default' => 'sync', 'mail.default' => 'array', 'chefconnect.mail.max_attempts' => 1]);
        Mail::extend('failing', static fn (): AbstractTransport => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('SMTP 421 Servicio no disponible');
            }

            public function __toString(): string
            {
                return 'failing://';
            }
        });
        config(['mail.mailers.failing' => ['transport' => 'failing']]);
        $this->app->forgetInstance(EmailDeliveryStore::class);
    }

    private function store(): EmailDeliveryStore
    {
        return $this->app->make(EmailDeliveryStore::class);
    }

    private function emails(): EmailDeliveries
    {
        return $this->app->make(EmailDeliveries::class);
    }

    private function admin(): Actor
    {
        return $this->world->actors['admin'];
    }

    private function send(string $kind, string $subject, bool $fail = false): int
    {
        config(['mail.default' => $fail ? 'failing' : 'array']);

        return $this->store()->enqueue(new EmailMessage('valeria@example.test', $subject, 'texto', '<p>html</p>'), $kind);
    }

    public function test_lista_con_filtros_por_estado_y_tipo_y_cuenta_por_estado(): void
    {
        $this->send('booking.paymentConfirmed', 'Reserva confirmada CCMX-1');
        $this->send('account.claimOpened', 'Reclamación CCMX-2', fail: true);
        $this->send('booking.paymentConfirmed', 'Reserva confirmada CCMX-3', fail: true);

        $all = $this->emails()->list($this->admin(), new EmailFilters, new PageRequest)->unwrap();
        $this->assertSame(3, $all->page->total);
        $this->assertSame(['account.claimOpened', 'booking.paymentConfirmed'], $all->kinds);
        $this->assertSame(['pending' => 0, 'sent' => 1, 'failed' => 2], $all->counts);

        $failed = $this->emails()->list($this->admin(), new EmailFilters([EmailDeliveryStatus::Failed], 'booking.paymentConfirmed'), new PageRequest)->unwrap();
        $this->assertSame(['Reserva confirmada CCMX-3'], array_map(static fn ($row): string => $row->subject, $failed->page->items));
        $this->assertSame('SMTP 421 Servicio no disponible', $failed->page->items[0]->lastError);

        $search = $this->emails()->list($this->admin(), new EmailFilters, new PageRequest(q: 'CCMX-2'))->unwrap();
        $this->assertSame(1, $search->page->total);
        $this->assertSame('forbidden', $this->emails()->list($this->world->actors['ally'], new EmailFilters, new PageRequest)->error()->errorCode->value);
    }

    public function test_el_detalle_trae_el_texto_y_el_html(): void
    {
        $id = $this->send('booking.paymentConfirmed', 'Reserva confirmada CCMX-1');

        $detail = $this->emails()->find($this->admin(), $id)->unwrap();
        $this->assertSame('texto', $detail->text);
        $this->assertSame('<p>html</p>', $detail->html);
        $this->assertSame(EmailDeliveryStatus::Sent, $detail->row->status);
        $this->assertSame('not_found', $this->emails()->find($this->admin(), 999_999)->error()->errorCode->value);
    }

    public function test_el_detalle_oculta_los_codigos_de_un_solo_uso_pero_el_reenvio_manda_el_enlace_completo(): void
    {
        $link = 'http://localhost:3000/auth/callback?code=SECRETO-123&next=%2Fes%2Freset-password';
        config(['mail.default' => 'failing']);
        $id = $this->store()->enqueue(new EmailMessage('valeria@example.test', 'Restablece tu contraseña', "Entra: {$link}", '<a href="'.str_replace('&', '&amp;', $link).'">Entrar</a>'), 'authLink.sendPasswordReset');

        $detail = $this->emails()->find($this->admin(), $id)->unwrap();
        $this->assertStringNotContainsString('SECRETO-123', $detail->text.$detail->html);
        $this->assertStringContainsString('code=•••&next=%2Fes%2Freset-password', $detail->text);
        $this->assertStringContainsString('SECRETO-123', (string) DB::table('email_deliveries')->where('id', $id)->value('body_text'));
    }

    public function test_reenviar_un_fallido_lo_entrega_y_queda_en_la_bitacora(): void
    {
        $id = $this->send('account.claimOpened', 'Reclamación CCMX-2', fail: true);
        $sent = $this->send('booking.paymentConfirmed', 'Reserva confirmada CCMX-1');

        $this->assertSame('forbidden', $this->emails()->resend($this->world->actors['diner'], $id)->error()->errorCode->value);
        $this->assertSame('invalid_transition', $this->emails()->resend($this->admin(), $sent)->error()->errorCode->value);

        config(['mail.default' => 'array']);
        $this->assertTrue($this->emails()->resend($this->admin(), $id)->isOk());

        $this->assertSame('sent', DB::table('email_deliveries')->where('id', $id)->value('status'));
        $audit = DB::table('audit_log')->where('action', 'email.resend')->sole();
        $this->assertSame((string) $id, $audit->entity_id);
        $this->assertSame($this->world->adminId, $audit->actor_id);
    }
}
