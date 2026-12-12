<?php

declare(strict_types=1);

namespace Tests\Integration\Mail;

use App\Application\ReadModels\BookingView;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\RefundOutcome;
use App\Domain\Booking\RefundTier;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Money;
use App\Infrastructure\Mail\EmailBookingNotifier;
use App\Infrastructure\Mail\EmailTemplate;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Integration\Mail\Support\BookingViews;
use Tests\Integration\Mail\Support\RecordingMailer;
use Tests\Support\Time;

/** Correos de la reserva (porta `tests/integration/email-notifier.test.ts`, con los mismos escenarios, y agrega los que faltaban). */
final class EmailBookingNotifierTest extends TestCase
{
    private RecordingMailer $mailer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer;
    }

    private function notifier(?string $whatsappNumber = null, ?RecordingMailer $mailer = null): EmailBookingNotifier
    {
        return new EmailBookingNotifier($mailer ?? $this->mailer, 'https://app.test', $whatsappNumber, 'ayuda@chefconnectmx.com');
    }

    public function test_una_solicitud_nueva_avisa_al_aliado_y_confirma_al_comensal_cada_uno_en_su_idioma(): void
    {
        // Thomas Reed prefiere inglés.
        $this->notifier()->requestReceived(BookingViews::requested(diner: BookingViews::thomas()));

        $toAlly = $this->mailer->to('mariana.ortega@example.test');
        $toDiner = $this->mailer->to('thomas.reed@example.test');
        $this->assertMatchesRegularExpression('/Nueva solicitud de reserva CCMX-/', $toAlly->subject);
        $this->assertStringContainsString('Thomas Reed quiere reservarte', $toAlly->text);
        $this->assertStringContainsString('Recibirás', $toAlly->text);
        $this->assertMatchesRegularExpression('/We received your request CCMX-/', $toDiner->subject);
        $this->assertStringContainsString("You haven't been charged", $toDiner->text);
        $this->assertStringContainsString('<html lang="es">', $toAlly->html);
        $this->assertStringContainsString('<html lang="en">', $toDiner->html);
        // El aliado responde desde su panel; el comensal ve su reserva.
        $this->assertStringContainsString('Responder solicitud: https://app.test/es/ally/requests', $toAlly->text);
        $this->assertStringContainsString('View my booking: https://app.test/en/bookings/'.BookingViews::FOLIO, $toDiner->text);
        $this->assertStringContainsString('Tienes hasta el lunes, 11 de enero de 2027, 12:00 p.m. para aceptar o rechazar', $toAlly->text);
    }

    public function test_al_aceptar_el_comensal_recibe_el_enlace_de_pago_y_la_fecha_limite(): void
    {
        $this->notifier()->requestAccepted(BookingViews::accepted());

        $this->assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->sent[0];
        $this->assertSame('valeria.moreno@example.test', $mail->to);
        $this->assertStringContainsString('https://pay.test/checkout/'.BookingViews::FOLIO, $mail->html);
        $this->assertStringContainsString('Pagar con Mercado Pago', $mail->text);
        $this->assertStringContainsString('paga antes del lunes, 11 de enero de 2027, 12:00 p.m.', $mail->text);
        $this->assertStringNotContainsString('no es reembolsable', $mail->text);
        $this->assertSame('Mariana Ortega aceptó tu solicitud: paga para confirmar', $mail->subject);
    }

    public function test_avisa_que_una_reserva_a_7_dias_o_menos_no_es_reembolsable(): void
    {
        $this->notifier()->requestAccepted(BookingViews::accepted(['startsAt' => Time::daysFromNow(5), 'nonRefundable' => true]));

        $this->assertStringContainsString('no es reembolsable', $this->mailer->sent[0]->text);
    }

    public function test_sin_enlace_de_pago_el_boton_lleva_a_la_reserva(): void
    {
        $this->notifier()->requestAccepted(BookingViews::accepted(['checkoutUrl' => null]));

        $this->assertStringContainsString('Ver mi reserva: https://app.test/es/bookings/'.BookingViews::FOLIO, $this->mailer->sent[0]->text);
    }

    public function test_escapa_el_texto_del_usuario_para_evitar_html_inyectado(): void
    {
        $this->notifier()->requestReceived(BookingViews::requested(['address' => '<script>alert(1)</script> Calle 5']));

        $html = $this->mailer->to('mariana.ortega@example.test')->html;
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; Calle 5', $html);
    }

    public function test_las_restricciones_de_salud_solo_se_comparten_con_el_aliado_si_hubo_consentimiento(): void
    {
        $this->notifier()->requestReceived(BookingViews::requested([
            'dietaryRestrictions' => 'Alergia a la nuez',
            'hasHealthRestrictions' => true,
            'sensitiveDataConsentAt' => Time::now(),
        ]));
        $this->assertStringContainsString('Alergia a la nuez', $this->mailer->to('mariana.ortega@example.test')->text);
        // El comensal no necesita verlas repetidas en su confirmación.
        $this->assertStringNotContainsString('Alergia a la nuez', $this->mailer->to('valeria.moreno@example.test')->text);

        $this->mailer->sent = [];
        $this->notifier()->requestReceived(BookingViews::requested([
            'startsAt' => Time::daysFromNow(40),
            'dietaryRestrictions' => 'Sin cilantro',
        ]));
        $this->assertStringNotContainsString('Sin cilantro', $this->mailer->to('mariana.ortega@example.test')->text);
    }

    public function test_el_boton_de_whatsapp_solo_aparece_si_hay_numero_oficial_configurado(): void
    {
        $view = BookingViews::accepted();

        $this->notifier()->paymentConfirmed($view);
        foreach ($this->mailer->sent as $mail) {
            $this->assertStringNotContainsString('wa.me', $mail->text);
        }

        $this->mailer->sent = [];
        $this->notifier('523221234567')->paymentConfirmed($view);
        $diner = $this->mailer->to('valeria.moreno@example.test');
        $this->assertStringContainsString('https://wa.me/523221234567?text=', $diner->text);
        $this->assertStringContainsString($view->booking->props->folio, $diner->text);
        $this->assertCount(2, $this->mailer->sent); // comensal y aliado
        // El texto va codificado como `encodeURIComponent`.
        $this->assertStringContainsString('?text=Hola%2C%20escribo%20sobre%20mi%20reserva%20'.BookingViews::FOLIO, $diner->text);
    }

    public function test_los_correos_no_incluyen_telefonos_el_contacto_pasa_por_el_whatsapp_oficial(): void
    {
        $view = BookingViews::accepted();
        $this->notifier('523221234567')->paymentConfirmed($view);

        $this->assertNotEmpty($this->mailer->sent);
        foreach ($this->mailer->sent as $mail) {
            $this->assertStringNotContainsString($view->diner->phone, $mail->text);
            $this->assertStringNotContainsString($view->diner->phone, $mail->html);
        }
    }

    public function test_la_fecha_va_en_hora_de_mexico_con_el_formato_de_cada_idioma(): void
    {
        // 10 de febrero de 2027, 20:30 hora de México (UTC−6).
        $startsAt = new \DateTimeImmutable('2027-02-11T02:30:00.000Z');
        $this->notifier()->requestReceived(BookingViews::requested(['startsAt' => $startsAt], diner: BookingViews::thomas()));

        $this->assertStringContainsString('Fecha y hora: miércoles, 10 de febrero de 2027, 8:30 p.m.', $this->mailer->to('mariana.ortega@example.test')->text);
        $this->assertStringContainsString('Date & time: Wednesday, February 10, 2027 at 8:30 PM', $this->mailer->to('thomas.reed@example.test')->text);
        $this->assertSame('domingo, 10 de enero de 2027, 12:00 p.m.', EmailTemplate::dateTime(Time::now(), Locale::Es));
        $this->assertSame('Sunday, January 10, 2027 at 12:00 PM', EmailTemplate::dateTime(Time::now(), Locale::En));
        $this->assertSame('domingo, 10 de enero de 2027, 12:05 a.m.', EmailTemplate::dateTime(new \DateTimeImmutable('2027-01-10T06:05:00Z'), Locale::Es));
    }

    public function test_los_montos_van_con_formato_de_moneda_y_el_aliado_ve_lo_que_recibe(): void
    {
        $this->notifier()->requestReceived(BookingViews::requested(diner: BookingViews::thomas()));

        $this->assertStringContainsString('Total: MX$5,000.00', $this->mailer->to('thomas.reed@example.test')->text);
        $ally = $this->mailer->to('mariana.ortega@example.test')->text;
        $this->assertStringContainsString('Recibirás: $4,100.00', $ally);
        $this->assertStringContainsString('Comensal: Thomas Reed', $ally);
        $this->assertStringContainsString('Lugar: Calle Mar 12, Sayulita (Sayulita)', $ally);
        $this->assertStringContainsString('Paquete: Paquete VIP', $ally);
    }

    public function test_rechazada_o_vencida_recomienda_alternativas_y_lleva_al_catalogo(): void
    {
        $alternatives = [BookingViews::alternative('Diego Salazar', 'diego-salazar'), BookingViews::alternative('Ana López', 'ana-lopez')];

        $this->notifier()->requestRejected(BookingViews::requested(), $alternatives);
        $this->notifier()->requestExpired(BookingViews::requested(diner: BookingViews::thomas()), []);

        [$rejected, $expired] = $this->mailer->sent;
        $this->assertSame('Mariana Ortega no puede atender tu solicitud', $rejected->subject);
        $this->assertStringContainsString('Estos aliados están disponibles en tu zona y fecha: Diego Salazar, Ana López.', $rejected->text);
        $this->assertStringContainsString('Buscar otro aliado: https://app.test/es/allies', $rejected->text);
        $this->assertSame('Your request '.BookingViews::FOLIO.' expired', $expired->subject);
        $this->assertStringContainsString('The request expired and the date was released. You were not charged.', $expired->text);
        $this->assertStringNotContainsString('These allies', $expired->text);
        $this->assertStringContainsString('Find another ally: https://app.test/en/allies', $expired->text);
    }

    public function test_la_cancelacion_le_explica_el_reembolso_solo_al_comensal(): void
    {
        $refund = static fn (int $cents): RefundOutcome => new RefundOutcome(
            CancelledBy::Diner, RefundTier::Partial, Money::fromCents($cents), Money::zero(), Money::zero(), Money::zero(), Money::zero(),
            GatewayFeeBearer::Diner, false,
        );

        $this->notifier()->bookingCancelled(BookingViews::view(), $refund(250_000));
        $this->assertStringContainsString('Te reembolsaremos $2,500.00.', $this->mailer->to('valeria.moreno@example.test')->text);
        $this->assertStringNotContainsString('reembols', $this->mailer->to('mariana.ortega@example.test')->text);
        $this->assertSame('Reserva cancelada '.BookingViews::FOLIO, $this->mailer->to('mariana.ortega@example.test')->subject);

        $this->mailer->sent = [];
        $this->notifier()->bookingCancelled(BookingViews::view(), $refund(0));
        $this->assertStringContainsString('esta reserva no tiene reembolso', $this->mailer->to('valeria.moreno@example.test')->text);

        $this->mailer->sent = [];
        $this->notifier()->bookingCancelled(BookingViews::view([], BookingViews::thomas()), null);
        $this->assertStringContainsString('There were no charges, so there is nothing to refund.', $this->mailer->to('thomas.reed@example.test')->text);
    }

    public function test_recordatorio_reprogramacion_y_servicio_concluido(): void
    {
        $view = BookingViews::view([], null, BookingViews::mariana(Locale::Es, AllyType::Mixologist));

        $this->notifier()->reminder($view, 24, 24);
        $this->assertCount(2, $this->mailer->sent);
        $this->assertSame(
            'Recordatorio: tu evento '.BookingViews::FOLIO.' es el martes, 9 de febrero de 2027, 12:00 p.m.',
            $this->mailer->to('valeria.moreno@example.test')->subject,
        );

        $this->mailer->sent = [];
        $this->notifier()->bookingRescheduled($view);
        $this->assertStringContainsString('Nueva fecha: martes, 9 de febrero de 2027, 12:00 p.m.', $this->mailer->to('mariana.ortega@example.test')->text);

        $this->mailer->sent = [];
        $this->notifier()->serviceCompleted($view);
        $this->assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->sent[0];
        $this->assertSame('¿Cómo te fue? Cuéntanos tu experiencia', $mail->subject);
        // El pie lleva al perfil público con el segmento de URL del idioma (`/es/mixologo/…`).
        $this->assertStringContainsString('https://app.test/es/mixologo/mariana-ortega', $mail->text);
    }

    public function test_la_plantilla_lleva_la_marca_y_el_buzon_de_ayuda_configurado(): void
    {
        // FRONTEND_URL con barra final: no se duplica la diagonal en los enlaces.
        $notifier = new EmailBookingNotifier($this->mailer, 'https://app.test/', null, 'soporte@chefconnect.test');
        $notifier->requestReceived(BookingViews::requested([], BookingViews::thomas()));

        $mail = $this->mailer->to('thomas.reed@example.test');
        $this->assertStringContainsString('#B28D42', $mail->html);
        $this->assertStringContainsString('background:#B28D42;color:#0A0A0A', $mail->html); // texto negro sobre dorado
        $this->assertStringEndsWith("—\nChefConnectMX · Questions? Write to soporte@chefconnect.test", $mail->text);
        $this->assertStringContainsString('Escríbenos a soporte@chefconnect.test', $this->mailer->to('mariana.ortega@example.test')->html);
        $this->assertStringStartsWith("Hi Thomas Reed,\n\n", $mail->text);
        $this->assertStringContainsString('<a href="https://app.test/en/bookings/'.BookingViews::FOLIO.'"', $mail->html);
        $this->assertStringNotContainsString('https://app.test//', $mail->text);
    }

    public function test_si_falla_un_destinatario_el_otro_igual_recibe_su_correo_y_se_relanza_el_error(): void
    {
        $mailer = new RecordingMailer(['mariana.ortega@example.test']);

        try {
            $this->notifier(null, $mailer)->requestReceived(BookingViews::requested());
            $this->fail('Debió relanzar el error del envío');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('mariana.ortega@example.test', $error->getMessage());
        }
        $this->assertCount(1, $mailer->sent);
        $this->assertSame('valeria.moreno@example.test', $mailer->sent[0]->to);
    }

    /** Cada aviso que va a dos personas manda exactamente dos correos, cada uno en su idioma. */
    public function test_cada_aviso_llega_a_quien_corresponde(): void
    {
        $view = BookingViews::accepted([], BookingViews::thomas(), BookingViews::mariana());
        $cases = [
            'requestReceived' => fn (BookingView $v) => $this->notifier()->requestReceived($v),
            'requestAccepted' => fn (BookingView $v) => $this->notifier()->requestAccepted($v),
            'paymentConfirmed' => fn (BookingView $v) => $this->notifier()->paymentConfirmed($v),
            'bookingCancelled' => fn (BookingView $v) => $this->notifier()->bookingCancelled($v, null),
            'reminder' => fn (BookingView $v) => $this->notifier()->reminder($v, 48, 24),
            'allyOnTheWay' => fn (BookingView $v) => $this->notifier()->allyOnTheWay($v),
            'bookingRescheduled' => fn (BookingView $v) => $this->notifier()->bookingRescheduled($v),
            'serviceCompleted' => fn (BookingView $v) => $this->notifier()->serviceCompleted($v),
        ];
        $expected = [
            'requestReceived' => ['mariana.ortega@example.test', 'thomas.reed@example.test'],
            'requestAccepted' => ['thomas.reed@example.test'],
            'paymentConfirmed' => ['thomas.reed@example.test', 'mariana.ortega@example.test'],
            'bookingCancelled' => ['thomas.reed@example.test', 'mariana.ortega@example.test'],
            'reminder' => ['thomas.reed@example.test', 'mariana.ortega@example.test'],
            'allyOnTheWay' => ['thomas.reed@example.test'],
            'bookingRescheduled' => ['thomas.reed@example.test', 'mariana.ortega@example.test'],
            'serviceCompleted' => ['thomas.reed@example.test'],
        ];

        foreach ($cases as $name => $notify) {
            $this->mailer->sent = [];
            $notify($view);
            $this->assertSame($expected[$name], array_map(static fn ($m) => $m->to, $this->mailer->sent), $name);
            foreach ($this->mailer->sent as $mail) {
                $lang = $mail->to === 'thomas.reed@example.test' ? 'en' : 'es';
                $this->assertStringContainsString("<html lang=\"{$lang}\">", $mail->html, $name);
            }
        }
    }
}
