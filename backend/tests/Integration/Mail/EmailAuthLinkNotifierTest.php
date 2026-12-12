<?php

declare(strict_types=1);

namespace Tests\Integration\Mail;

use App\Application\Ports\Recipient;
use App\Domain\Shared\Locale;
use App\Infrastructure\Mail\EmailAuthLinkNotifier;
use PHPUnit\Framework\TestCase;
use Tests\Integration\Mail\Support\RecordingMailer;

/** Correos con enlaces de un solo uso: verificación del correo y restablecimiento de contraseña. */
final class EmailAuthLinkNotifierTest extends TestCase
{
    private const URL = 'https://app.test/auth/callback?code=abc123&next=/es/reset-password';

    private RecordingMailer $mailer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer;
    }

    private function notifier(int $ttlMinutes = 60): EmailAuthLinkNotifier
    {
        return new EmailAuthLinkNotifier($this->mailer, 'ayuda@chefconnect.test', $ttlMinutes);
    }

    public function test_la_verificacion_del_correo_llega_en_el_idioma_de_la_persona_con_su_enlace(): void
    {
        $this->notifier()->sendEmailVerification(new Recipient('Valeria Moreno', 'valeria.moreno@example.test', Locale::Es), self::URL);
        $this->notifier()->sendEmailVerification(new Recipient('Thomas Reed', 'thomas.reed@example.test', Locale::En), self::URL);

        [$es, $en] = $this->mailer->sent;
        $this->assertSame('valeria.moreno@example.test', $es->to);
        $this->assertSame('Confirma tu correo', $es->subject);
        $this->assertStringStartsWith("Hola Valeria Moreno,\n\n", $es->text);
        $this->assertStringContainsString('El enlace vence en una hora.', $es->text);
        $this->assertStringContainsString('Confirmar mi correo: '.self::URL, $es->text);
        $this->assertStringContainsString('<html lang="es">', $es->html);
        // En el HTML el enlace va escapado (`&` → `&amp;`).
        $this->assertStringContainsString('href="https://app.test/auth/callback?code=abc123&amp;next=/es/reset-password"', $es->html);

        $this->assertSame('Confirm your email', $en->subject);
        $this->assertStringContainsString('The link expires in one hour.', $en->text);
        $this->assertStringContainsString('Confirm my email: '.self::URL, $en->text);
        $this->assertStringContainsString('<html lang="en">', $en->html);
    }

    public function test_el_restablecimiento_de_contrasena_usa_el_texto_del_ts(): void
    {
        $this->notifier()->sendPasswordReset(new Recipient('Valeria Moreno', 'valeria.moreno@example.test', Locale::Es), self::URL);
        $this->notifier()->sendPasswordReset(new Recipient('Thomas Reed', 'thomas.reed@example.test', Locale::En), self::URL);

        [$es, $en] = $this->mailer->sent;
        $this->assertSame('Restablece tu contraseña', $es->subject);
        $this->assertStringContainsString('Recibimos una solicitud para restablecer tu contraseña. El enlace vence en una hora. Si no fuiste tú, ignora este correo.', $es->text);
        $this->assertStringContainsString('Elegir nueva contraseña: '.self::URL, $es->text);
        $this->assertSame('Reset your password', $en->subject);
        $this->assertStringContainsString('We received a request to reset your password. The link expires in one hour. If it was not you, ignore this email.', $en->text);
        $this->assertStringContainsString('Choose a new password: '.self::URL, $en->text);
    }

    public function test_la_vigencia_del_enlace_sigue_la_configuracion(): void
    {
        $this->notifier(30)->sendPasswordReset(new Recipient('Valeria', 'v@example.test', Locale::Es), self::URL);
        $this->notifier(120)->sendEmailVerification(new Recipient('Thomas', 't@example.test', Locale::En), self::URL);

        $this->assertStringContainsString('El enlace vence en 30 minutos.', $this->mailer->sent[0]->text);
        $this->assertStringContainsString('The link expires in 2 hours.', $this->mailer->sent[1]->text);
    }

    public function test_escapa_el_nombre_de_la_persona_en_el_html(): void
    {
        $this->notifier()->sendEmailVerification(new Recipient('<img src=x onerror=alert(1)>', 'x@example.test', Locale::Es), self::URL);

        $html = $this->mailer->sent[0]->html;
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('Hola &lt;img src=x onerror=alert(1)&gt;,', $html);
    }
}
