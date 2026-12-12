<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\Clock;
use App\Application\Ports\EmailMessage;
use App\Application\Ports\Risk\EmailOutbox;
use App\Domain\Shared\MexicoTime;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Throwable;

/**
 * Bandeja de salida transaccional (M-07), en la capa de transporte: los notificadores siguen llamando a `Mailer::send` y aquí cada
 * correo se guarda en `email_deliveries` (pendiente) y se despacha `DeliverEmail`. Cada intento:
 *
 *  1. toma un candado de la fila (`locked_until`), para que dos procesos no manden el mismo correo;
 *  2. lo envía por el transporte de Laravel (`MAIL_MAILER`: `smtp` en producción, `outbox` en desarrollo → `/dev/outbox`);
 *  3. si sale, `sent` con su hora; si falla, guarda el error y programa el siguiente intento con espera exponencial
 *     (`backoff_seconds` × 2^(intento − 1), tope `max_backoff_seconds`); al agotar `max_attempts` queda `failed` y el
 *     administrador lo puede reenviar desde «Correos».
 *
 * Los valores por defecto aplican aunque la configuración aún no los tenga (un trabajador de la cola que arrancó antes del cambio).
 */
final class EmailDeliveryStore implements EmailOutbox
{
    /** Duración del candado de un intento (si el proceso muere, otro lo retoma después). */
    private const LEASE_SECONDS = 300;

    /** Tolerancia para un trabajo con retraso que llega un poco antes de su hora. */
    private const EARLY_SECONDS = 5;

    private const MAX_ERROR = 1000;

    private readonly int $maxAttempts;

    private readonly int $backoffSeconds;

    private readonly int $maxBackoffSeconds;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
        private readonly MailFactory $mail,
        private readonly Dispatcher $bus,
        private readonly DevMailOutage $outage,
        private readonly LoggerInterface $logger,
        #[Config('chefconnect.mail.max_attempts')]
        mixed $maxAttempts = null,
        #[Config('chefconnect.mail.backoff_seconds')]
        mixed $backoffSeconds = null,
        #[Config('chefconnect.mail.max_backoff_seconds')]
        mixed $maxBackoffSeconds = null,
    ) {
        $this->maxAttempts = max(1, is_numeric($maxAttempts) ? (int) $maxAttempts : 5);
        $this->backoffSeconds = max(1, is_numeric($backoffSeconds) ? (int) $backoffSeconds : 60);
        $this->maxBackoffSeconds = max($this->backoffSeconds, is_numeric($maxBackoffSeconds) ? (int) $maxBackoffSeconds : 3600);
    }

    /** Guarda el correo como pendiente y despacha su primer intento. Devuelve su id. */
    public function enqueue(EmailMessage $message, string $kind): int
    {
        $now = Sql::dateTime($this->clock->now());
        $id = (int) $this->db->table('email_deliveries')->insertGetId([
            'kind' => $kind,
            'to_address' => mb_substr($message->to, 0, 255),
            'subject' => mb_substr($message->subject, 0, 255),
            'body_text' => $message->text,
            'body_html' => $message->html,
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->bus->dispatch(new DeliverEmail($id));

        return $id;
    }

    /** Un intento de entrega (lo ejecuta `DeliverEmail`). Si no le toca o otro proceso lo tiene, no hace nada. */
    public function attempt(int $id): void
    {
        $now = $this->clock->now();
        $claimed = $this->db->table('email_deliveries')
            ->where('id', $id)
            ->where('status', 'pending')
            ->where(static fn ($q) => $q->whereNull('next_attempt_at')
                ->orWhere('next_attempt_at', '<=', Sql::dateTime(MexicoTime::addMilliseconds($now, self::EARLY_SECONDS * 1000))))
            ->where(static fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', Sql::dateTime($now)))
            ->update([
                'locked_until' => Sql::dateTime(MexicoTime::addMilliseconds($now, self::LEASE_SECONDS * 1000)),
                'updated_at' => Sql::dateTime($now),
            ]);
        if ($claimed === 0) {
            return;
        }
        $row = $this->db->table('email_deliveries')->where('id', $id)->first();
        if ($row === null) {
            return;
        }
        $attempts = (int) $row->attempts + 1;

        try {
            if ($this->outage->active()) {
                throw new TransportException('Servidor de correo simulado caído (herramienta de desarrollo)');
            }
            $this->mail->mailer()->to((string) $row->to_address)->send(new OutgoingEmail(new EmailMessage(
                (string) $row->to_address,
                (string) $row->subject,
                (string) $row->body_text,
                (string) $row->body_html,
            )));
        } catch (Throwable $error) {
            $this->failed($id, $attempts, $error, (string) $row->kind);

            return;
        }

        $sentAt = Sql::dateTime($this->clock->now());
        $this->db->table('email_deliveries')->where('id', $id)->update([
            'status' => 'sent',
            'attempts' => $attempts,
            'last_error' => null,
            'next_attempt_at' => null,
            'locked_until' => null,
            'sent_at' => $sentAt,
            'updated_at' => $sentAt,
        ]);
    }

    /**
     * Intenta los correos pendientes cuyo turno ya llegó (red de seguridad del planificador: un trabajo perdido o un proceso que
     * murió a mitad de un intento). Devuelve cuántos revisó.
     */
    public function retryDue(int $limit = 100): int
    {
        $now = Sql::dateTime($this->clock->now());
        $ids = $this->db->table('email_deliveries')
            ->where('status', 'pending')
            ->where('next_attempt_at', '<=', $now)
            ->where(static fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', $now))
            ->orderBy('next_attempt_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->all();
        foreach ($ids as $id) {
            $this->attempt((int) $id);
        }

        return count($ids);
    }

    public function requeueFailed(int $id): bool
    {
        $now = Sql::dateTime($this->clock->now());
        $updated = $this->db->table('email_deliveries')->where('id', $id)->where('status', 'failed')->update([
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => $now,
            'locked_until' => null,
            'updated_at' => $now,
        ]);
        if ($updated === 0) {
            return false;
        }
        $this->bus->dispatch(new DeliverEmail($id));

        return true;
    }

    /** Espera antes del intento `$attempt + 1`: base × 2^(intento − 1), con tope. */
    public function backoffSeconds(int $attempt): int
    {
        return (int) min($this->maxBackoffSeconds, $this->backoffSeconds * (2 ** max(0, $attempt - 1)));
    }

    private function failed(int $id, int $attempts, Throwable $error, string $kind): void
    {
        $now = $this->clock->now();
        $exhausted = $attempts >= $this->maxAttempts;
        $next = $exhausted ? null : MexicoTime::addMilliseconds($now, $this->backoffSeconds($attempts) * 1000);
        $this->db->table('email_deliveries')->where('id', $id)->update([
            'status' => $exhausted ? 'failed' : 'pending',
            'attempts' => $attempts,
            'last_error' => mb_substr($error->getMessage(), 0, self::MAX_ERROR),
            'next_attempt_at' => $next === null ? null : Sql::dateTime($next),
            'locked_until' => null,
            'updated_at' => Sql::dateTime($now),
        ]);

        $context = ['emailId' => $id, 'kind' => $kind, 'attempts' => $attempts, 'error' => $error->getMessage()];
        if ($exhausted) {
            $this->logger->error('Correo fallido: se agotaron los intentos', $context);

            return;
        }
        $this->logger->warning('No se pudo enviar un correo; se reintentará', $context);
        $this->schedule($id, $next);
    }

    private function schedule(int $id, ?DateTimeImmutable $at): void
    {
        $job = new DeliverEmail($id);
        if ($at !== null) {
            $job->delay($at);
        }
        $this->bus->dispatch($job);
    }
}
