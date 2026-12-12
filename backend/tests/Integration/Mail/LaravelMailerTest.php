<?php

declare(strict_types=1);

namespace Tests\Integration\Mail;

use App\Application\Ports\EmailMessage;
use App\Application\Ports\Mailer;
use App\Application\Ports\Recipient;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Money;
use App\Infrastructure\Mail\EmailAccountNotifier;
use App\Infrastructure\Mail\EmailDeliveryStore;
use App\Infrastructure\Mail\LaravelMailer;
use App\Infrastructure\Mail\Outbox;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;
use Tests\IntegrationTestCase;
use Tests\Support\Time;

/**
 * El correo sale por Laravel a través de la bandeja de salida (M-07): cada correo queda en `email_deliveries` con su tipo y su
 * estado, y el trabajo `DeliverEmail` lo entrega con reintentos y espera exponencial. En desarrollo el transporte `outbox` lo guarda
 * en `outbox_messages` (`/dev/outbox` sigue funcionando).
 */
final class LaravelMailerTest extends IntegrationTestCase
{
    private static function message(string $to = 'valeria.moreno@example.test'): EmailMessage
    {
        return new EmailMessage($to, 'Reserva confirmada CCMX-TEST0001', "Hola Valeria,\n\nTu reserva está confirmada.", '<!doctype html><html lang="es"><body><p>Tu reserva está confirmada.</p></body></html>');
    }

    /** Transporte que siempre falla (SMTP caído). */
    private function useFailingTransport(): void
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
        config(['mail.mailers.failing' => ['transport' => 'failing'], 'mail.default' => 'failing', 'queue.default' => 'sync']);
    }

    /** @return object{status: string, attempts: int, kind: string, last_error: ?string, next_attempt_at: ?string, sent_at: ?string} */
    private static function delivery(): object
    {
        /** @var object{status: string, attempts: int, kind: string, last_error: ?string, next_attempt_at: ?string, sent_at: ?string} */
        return DB::table('email_deliveries')->sole();
    }

    public function test_el_puerto_mailer_se_resuelve_al_correo_de_laravel(): void
    {
        $this->assertInstanceOf(LaravelMailer::class, $this->app->make(Mailer::class));
    }

    public function test_con_la_cola_sync_se_guarda_en_la_bandeja_y_se_envia_al_momento_con_el_remitente_configurado(): void
    {
        config(['mail.default' => 'array', 'queue.default' => 'sync', 'mail.from.address' => 'ayuda@chefconnect.test', 'mail.from.name' => 'ChefConnectMX']);

        $this->app->make(LaravelMailer::class)->send(self::message());

        $sent = $this->arrayTransport()->messages();
        $this->assertCount(1, $sent);
        $email = $sent->first()?->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('valeria.moreno@example.test', $email->getTo()[0]->getAddress());
        $this->assertSame('ayuda@chefconnect.test', $email->getFrom()[0]->getAddress());
        $this->assertSame('ChefConnectMX', $email->getFrom()[0]->getName());
        $this->assertSame('Reserva confirmada CCMX-TEST0001', $email->getSubject());
        $this->assertSame("Hola Valeria,\n\nTu reserva está confirmada.", $email->getTextBody());
        $this->assertStringContainsString('<p>Tu reserva está confirmada.</p>', (string) $email->getHtmlBody());

        $row = self::delivery();
        $this->assertSame('sent', $row->status);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertSame('other', $row->kind);
        $this->assertNull($row->last_error);
        $this->assertSame(Time::now()->format('Y-m-d H:i:s.v'), (new \DateTimeImmutable((string) $row->sent_at))->format('Y-m-d H:i:s.v'));
    }

    public function test_el_tipo_es_el_aviso_que_mando_el_correo(): void
    {
        config(['mail.default' => 'array', 'queue.default' => 'sync']);
        $notifier = new EmailAccountNotifier($this->app->make(Mailer::class), 'http://localhost:3000', 'ayuda@chefconnect.test');

        $notifier->payoutRegistered(new Recipient('Mariana', 'mariana@example.test', Locale::Es), Money::pesos(6396), 'SPEI-1', 1);

        $this->assertSame('account.payoutRegistered', self::delivery()->kind);
    }

    public function test_con_la_cola_database_el_correo_queda_pendiente_hasta_que_corre_el_trabajo(): void
    {
        config(['mail.default' => 'array', 'queue.default' => 'database']);

        $this->app->make(LaravelMailer::class)->send(self::message());

        $this->assertCount(0, $this->arrayTransport()->messages());
        $this->assertSame('pending', self::delivery()->status);
        $this->assertSame(1, DB::table('jobs')->count());

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertCount(1, $this->arrayTransport()->messages());
        $this->assertSame('sent', self::delivery()->status);
    }

    public function test_un_fallo_se_reintenta_con_espera_exponencial_y_al_agotar_los_intentos_queda_fallido(): void
    {
        $this->useFailingTransport();
        config(['chefconnect.mail.max_attempts' => 3, 'chefconnect.mail.backoff_seconds' => 60]);
        $this->app->forgetInstance(EmailDeliveryStore::class);
        $store = $this->app->make(EmailDeliveryStore::class);

        $this->app->make(LaravelMailer::class)->send(self::message());

        $row = self::delivery();
        $this->assertSame('pending', $row->status);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertSame('Connection refused', $row->last_error);
        $this->assertSame(Time::hoursFromNow(1 / 60)->format('Y-m-d H:i:s.v'), (new \DateTimeImmutable((string) $row->next_attempt_at))->format('Y-m-d H:i:s.v'));

        // Antes de su turno no se intenta; a su hora sí, y la espera se duplica.
        $this->assertSame(0, $store->retryDue());
        $this->clock->advanceHours(1 / 60);
        $this->assertSame(1, $store->retryDue());
        $row = self::delivery();
        $this->assertSame(2, (int) $row->attempts);
        $this->assertSame(Time::hoursFromNow(3 / 60)->format('Y-m-d H:i:s.v'), (new \DateTimeImmutable((string) $row->next_attempt_at))->format('Y-m-d H:i:s.v'));

        $this->clock->advanceHours(2 / 60);
        $store->retryDue();
        $row = self::delivery();
        $this->assertSame('failed', $row->status);
        $this->assertSame(3, (int) $row->attempts);
        $this->assertNull($row->next_attempt_at);
        $this->assertTrue($this->logger->has('error', 'Correo fallido: se agotaron los intentos'));
    }

    public function test_un_correo_fallido_se_reenvia_con_los_intentos_en_cero(): void
    {
        $this->useFailingTransport();
        config(['chefconnect.mail.max_attempts' => 1]);
        $this->app->forgetInstance(EmailDeliveryStore::class);
        $store = $this->app->make(EmailDeliveryStore::class);
        $this->app->make(LaravelMailer::class)->send(self::message());
        $id = (int) DB::table('email_deliveries')->value('id');
        $this->assertSame('failed', self::delivery()->status);

        // El servidor vuelve: el reenvío lo entrega.
        config(['mail.default' => 'array']);
        $this->assertTrue($store->requeueFailed($id));
        $this->assertSame('sent', self::delivery()->status);
        $this->assertSame(1, (int) self::delivery()->attempts);
        $this->assertFalse($store->requeueFailed($id), 'un correo enviado no se reenvía');
    }

    public function test_con_mail_mailer_outbox_el_correo_queda_en_la_bandeja_de_desarrollo(): void
    {
        config(['mail.default' => 'outbox', 'queue.default' => 'sync']);

        $this->app->make(Mailer::class)->send(self::message());

        $row = DB::table('outbox_messages')->sole();
        $this->assertSame('valeria.moreno@example.test', $row->to_address);
        $this->assertSame('Reserva confirmada CCMX-TEST0001', $row->subject);
        $this->assertSame("Hola Valeria,\n\nTu reserva está confirmada.", $row->body_text);
        $this->assertStringContainsString('<p>Tu reserva está confirmada.</p>', $row->body_html);
        $this->assertSame(Time::now()->format('Y-m-d H:i:s.v'), (new \DateTimeImmutable($row->created_at))->format('Y-m-d H:i:s.v'));
        $this->assertSame('sent', self::delivery()->status);
    }

    public function test_la_bandeja_devuelve_los_mas_recientes_primero(): void
    {
        $outbox = $this->app->make(Outbox::class);
        $outbox->store('a@example.test', 'Primero', 'a', '<p>a</p>');
        $this->clock->advanceHours(1);
        $outbox->store('b@example.test', 'Segundo', 'b', '<p>b</p>');
        $outbox->store('c@example.test', 'Tercero', 'c', '<p>c</p>');

        $latest = $outbox->latest(2);

        $this->assertSame(['Tercero', 'Segundo'], array_map(static fn ($m) => $m->subject, $latest));
        $this->assertEquals(Time::hoursFromNow(1), $latest[0]->createdAt);
        $this->assertSame('c@example.test', $latest[0]->to);
        $this->assertSame('<p>c</p>', $latest[0]->html);
    }

    private function arrayTransport(): ArrayTransport
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }
}
