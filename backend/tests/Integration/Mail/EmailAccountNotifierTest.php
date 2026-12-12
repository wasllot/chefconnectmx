<?php

declare(strict_types=1);

namespace Tests\Integration\Mail;

use App\Application\Ports\Recipient;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Money;
use App\Infrastructure\Mail\EmailAccountNotifier;
use PHPUnit\Framework\TestCase;
use Tests\Integration\Mail\Support\RecordingMailer;

/** Avisos de cuenta (solicitudes de aliados, moderación, liquidaciones, reclamaciones): idioma, enlaces y escape de HTML. */
final class EmailAccountNotifierTest extends TestCase
{
    private const SUPPORT = 'ayuda@chefconnect.test';

    private RecordingMailer $mailer;

    private EmailAccountNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer;
        $this->notifier = new EmailAccountNotifier($this->mailer, 'https://app.test', self::SUPPORT);
    }

    private static function mariana(Locale $locale = Locale::Es): Recipient
    {
        return new Recipient('Mariana Ortega', 'mariana.ortega@example.test', $locale);
    }

    private static function thomas(): Recipient
    {
        return new Recipient('Thomas Reed', 'thomas.reed@example.test', Locale::En);
    }

    public function test_una_solicitud_de_aliado_avisa_al_equipo_en_espanol(): void
    {
        $this->notifier->allyApplicationReceived('Ana <b>López</b>', 'ana@example.test');

        $mail = $this->mailer->to(self::SUPPORT);
        $this->assertSame('Nueva solicitud de aliado: Ana <b>López</b>', $mail->subject);
        $this->assertStringStartsWith("Equipo ChefConnectMX,\n\n", $mail->text);
        $this->assertStringContainsString('Ana <b>López</b> (ana@example.test) envió su solicitud de alta.', $mail->text);
        $this->assertStringContainsString('Revisar solicitudes: https://app.test/es/admin/allies', $mail->text);
        $this->assertStringContainsString('Ana &lt;b&gt;López&lt;/b&gt;', $mail->html);
        $this->assertStringNotContainsString('<b>', $mail->html);
        $this->assertStringContainsString('<html lang="es">', $mail->html);
    }

    public function test_la_revision_de_la_solicitud_llega_en_el_idioma_del_aliado(): void
    {
        $this->notifier->allyApplicationReviewed(self::mariana(Locale::En), true, null);
        $approved = $this->mailer->sent[0];
        $this->assertSame('Your application was approved!', $approved->subject);
        $this->assertStringContainsString('you are now a ChefConnectMX ally', $approved->text);
        $this->assertStringContainsString('Go to my dashboard: https://app.test/en/ally/profile', $approved->text);

        $this->mailer->sent = [];
        $this->notifier->allyApplicationReviewed(self::mariana(), false, 'Falta la INE "vigente" & <legible>');
        $rejected = $this->mailer->sent[0];
        $this->assertSame('Sobre tu solicitud en ChefConnectMX', $rejected->subject);
        $this->assertStringContainsString("Por ahora no pudimos aprobar tu solicitud.\n\nMotivo: Falta la INE \"vigente\" & <legible>\n\nPuedes corregir", $rejected->text);
        $this->assertStringContainsString('Motivo: Falta la INE &quot;vigente&quot; &amp; &lt;legible&gt;', $rejected->html);
        $this->assertStringContainsString('Ir a mi panel: https://app.test/es/ally/profile', $rejected->text);

        $this->mailer->sent = [];
        $this->notifier->allyApplicationReviewed(self::mariana(), false, null);
        $this->assertStringNotContainsString('Motivo', $this->mailer->sent[0]->text);
    }

    public function test_el_aviso_por_contratacion_externa_distingue_la_primera_falta_de_la_baja(): void
    {
        $this->notifier->allyWarned(self::mariana(), false, 'Cobró por fuera a un comensal');
        $this->notifier->allyWarned(self::mariana(Locale::En), true, 'Second offense <i>confirmed</i>');

        [$warning, $removal] = $this->mailer->sent;
        $this->assertSame('Aviso por contratación fuera de la plataforma', $warning->subject);
        $this->assertStringContainsString('Es una primera falta y solo es un aviso', $warning->text);
        $this->assertStringContainsString('Detalle: Cobró por fuera a un comensal', $warning->text);
        $this->assertSame('Your ally account was removed', $removal->subject);
        $this->assertStringContainsString('Details: Second offense &lt;i&gt;confirmed&lt;/i&gt;', $removal->html);
    }

    public function test_la_transferencia_registrada_lleva_monto_y_referencia(): void
    {
        $this->notifier->payoutRegistered(self::mariana(), Money::fromCents(1_234_550), 'SPEI-998877', 3);
        $this->notifier->payoutRegistered(self::mariana(Locale::En), Money::fromCents(410_000), 'SPEI-1', 1);

        [$es, $en] = $this->mailer->sent;
        $this->assertSame('Te enviamos una transferencia', $es->subject);
        $this->assertStringContainsString('Registramos una transferencia por $12,345.50 que cubre 3 servicio(s).', $es->text);
        $this->assertStringContainsString('Referencia: SPEI-998877', $es->text);
        $this->assertSame('We sent you a transfer', $en->subject);
        $this->assertStringContainsString('We recorded a transfer of MX$4,100.00 covering 1 service(s).', $en->text);
        $this->assertStringContainsString('Reference: SPEI-1', $en->text);
    }

    public function test_una_reclamacion_avisa_al_equipo_y_al_aliado_en_su_idioma(): void
    {
        $this->notifier->claimOpened('CCMX-ABCD2345', ClaimType::Health, 'Me <b>enfermé</b> después de la cena', self::thomas(), self::mariana(Locale::En));

        $this->assertCount(2, $this->mailer->sent);
        $team = $this->mailer->to(self::SUPPORT);
        $this->assertSame('Reclamación abierta: CCMX-ABCD2345', $team->subject);
        $this->assertStringContainsString('Thomas Reed abrió una reclamación por afectación a la salud.', $team->text);
        $this->assertStringContainsString('Me &lt;b&gt;enfermé&lt;/b&gt; después de la cena', $team->html);
        $this->assertStringContainsString('Resolver reclamación: https://app.test/es/admin/claims', $team->text);

        $ally = $this->mailer->to('mariana.ortega@example.test');
        $this->assertSame('Claim on booking CCMX-ABCD2345', $ally->subject);
        $this->assertStringContainsString('The guest reported a health impact.', $ally->text);
        // La descripción del comensal no se reenvía al aliado.
        $this->assertStringNotContainsString('enferm', $ally->text);
    }

    public function test_la_resolucion_de_la_reclamacion_llega_a_ambas_partes(): void
    {
        $this->notifier->claimResolved('CCMX-ABCD2345', 'Reembolso parcial de $500', self::thomas(), self::mariana());

        $this->assertSame(['thomas.reed@example.test', 'mariana.ortega@example.test'], array_map(static fn ($m) => $m->to, $this->mailer->sent));
        $this->assertSame('Claim resolved: CCMX-ABCD2345', $this->mailer->sent[0]->subject);
        $this->assertStringContainsString('Resolution: Reembolso parcial de $500', $this->mailer->sent[0]->text);
        $this->assertSame('Reclamación resuelta: CCMX-ABCD2345', $this->mailer->sent[1]->subject);
        $this->assertStringContainsString('Resolución: Reembolso parcial de $500', $this->mailer->sent[1]->text);
    }

    public function test_los_tipos_de_reclamacion_se_nombran_en_cada_idioma(): void
    {
        foreach ([
            [ClaimType::Noncompliance, 'incumplimiento del servicio', 'service not delivered'],
            [ClaimType::Damage, 'daños', 'damages'],
        ] as [$type, $es, $en]) {
            $this->mailer->sent = [];
            $this->notifier->claimOpened('CCMX-1', $type, 'x', self::thomas(), self::mariana(Locale::En));
            $this->assertStringContainsString("reclamación por {$es}.", $this->mailer->to(self::SUPPORT)->text);
            $this->assertStringContainsString("reported a {$en}.", $this->mailer->to('mariana.ortega@example.test')->text);
        }
    }
}
