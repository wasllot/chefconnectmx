<?php

declare(strict_types=1);

namespace Tests\Integration\Mail;

use App\Domain\Booking\Allergen;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Locale;
use App\Infrastructure\Mail\EmailBookingNotifier;
use PHPUnit\Framework\TestCase;
use Tests\Integration\Mail\Support\BookingViews;
use Tests\Integration\Mail\Support\RecordingMailer;
use Tests\Support\Time;

/** Correos de la operación de reservas (F5): alergias, mensaje de rechazo, recordatorios por tramo y «va en camino». */
final class OperationsEmailsTest extends TestCase
{
    private RecordingMailer $mailer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailer = new RecordingMailer;
    }

    private function notifier(): EmailBookingNotifier
    {
        return new EmailBookingNotifier($this->mailer, 'https://app.test', null, 'ayuda@chefconnectmx.com');
    }

    /** @return array<string, mixed> */
    private static function withAllergies(): array
    {
        return [
            'allergens' => [Allergen::Peanut, Allergen::Sesame],
            'allergySeverity' => AllergySeverity::Severe,
            'hasHealthRestrictions' => true,
            'sensitiveDataConsentAt' => Time::now(),
            'dietaryRestrictions' => 'Anafilaxia al cacahuate',
        ];
    }

    public function test_el_aliado_ve_las_alergias_y_su_gravedad_en_la_solicitud(): void
    {
        $this->notifier()->requestReceived(BookingViews::requested(self::withAllergies()));

        $toAlly = $this->mailer->to('mariana.ortega@example.test')->text;
        $this->assertStringContainsString('Alergias: Cacahuate, Ajonjolí (alergia grave)', $toAlly);
        $this->assertStringContainsString('Restricciones alimentarias: Anafilaxia al cacahuate', $toAlly);
    }

    public function test_sin_consentimiento_el_aliado_no_ve_las_alergias(): void
    {
        $this->notifier()->requestReceived(BookingViews::requested([...self::withAllergies(), 'sensitiveDataConsentAt' => null]));

        $this->assertStringNotContainsString('Alergias', $this->mailer->to('mariana.ortega@example.test')->text);
    }

    public function test_el_rechazo_lleva_el_mensaje_que_escribio_el_aliado(): void
    {
        $view = BookingViews::requested(['status' => BookingStatus::Rejected, 'rejectionReason' => 'unavailable: Ese día ya tengo una boda, ¡lo siento!']);
        $this->notifier()->requestRejected($view, []);

        $this->assertStringContainsString('Mensaje de Mariana Ortega: «Ese día ya tengo una boda, ¡lo siento!»', $this->mailer->to('valeria.moreno@example.test')->text);

        $this->mailer->sent = [];
        $this->notifier()->requestRejected(BookingViews::requested(['status' => BookingStatus::Rejected, 'rejectionReason' => 'location']), []);
        $this->assertStringNotContainsString('Mensaje de', $this->mailer->to('valeria.moreno@example.test')->text);
    }

    public function test_el_recordatorio_de_24_horas_pide_al_aliado_confirmar_su_asistencia(): void
    {
        $this->notifier()->reminder(BookingViews::view(self::withAllergies()), 24, 24);

        $toAlly = $this->mailer->to('mariana.ortega@example.test');
        $this->assertStringStartsWith('Confirma tu asistencia: evento '.BookingViews::FOLIO, $toAlly->subject);
        $this->assertStringContainsString('Confirmar asistencia: https://app.test/es/ally/today', $toAlly->text);
        $toDiner = $this->mailer->to('valeria.moreno@example.test');
        $this->assertStringContainsString('es en las próximas 24 horas', $toDiner->text);
        $this->assertStringContainsString('Alergias registradas: Cacahuate, Ajonjolí (alergia grave)', $toDiner->text);
    }

    public function test_cada_tramo_tiene_su_mensaje(): void
    {
        $view = BookingViews::view([], null, BookingViews::mariana(Locale::En));

        $this->notifier()->reminder($view, 168, 24);
        $this->assertStringContainsString('Checklist: confirm groceries', $this->mailer->to('mariana.ortega@example.test')->text);
        $this->assertStringContainsString('Revisa que la dirección, el número de invitados y las alergias', $this->mailer->to('valeria.moreno@example.test')->text);
        $this->assertStringNotContainsString('Alergias registradas', $this->mailer->to('valeria.moreno@example.test')->text);

        $this->mailer->sent = [];
        $this->notifier()->reminder($view, 3, 24);
        $this->assertStringContainsString('tap “On my way” in your dashboard', $this->mailer->to('mariana.ortega@example.test')->text);
        $this->assertStringContainsString('Te avisaremos por correo cuando vaya en camino', $this->mailer->to('valeria.moreno@example.test')->text);
    }

    public function test_va_en_camino_avisa_al_comensal_en_su_idioma(): void
    {
        $this->notifier()->allyOnTheWay(BookingViews::view([], BookingViews::thomas()));

        $this->assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->to('thomas.reed@example.test');
        $this->assertSame('Mariana Ortega is on the way', $mail->subject);
        $this->assertStringContainsString('has left for your event on', $mail->text);
    }
}
