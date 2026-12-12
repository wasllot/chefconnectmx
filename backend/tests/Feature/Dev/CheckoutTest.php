<?php

declare(strict_types=1);

namespace Tests\Feature\Dev;

use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentWebhookVerifier;
use App\Domain\Booking\BookingStatus;
use App\Infrastructure\Payments\SimulatedPaymentGateway;
use App\Infrastructure\Payments\SimulatedWebhookVerifier;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bookings\BookingApiTestCase;

/**
 * Pago simulado (`/api/v1/dev/checkout/{folio}` y `/pay`): solo en desarrollo, sin sesión, con la pasarela y el verificador
 * simulados REALES (no los dobles), para recorrer el mismo camino que en `npm run dev`.
 */
final class CheckoutTest extends BookingApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(PaymentGateway::class, $this->app->make(SimulatedPaymentGateway::class));
        $this->app->instance(PaymentWebhookVerifier::class, $this->app->make(SimulatedWebhookVerifier::class));
    }

    private function enableDevTools(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'local');
        config(['chefconnect.dev_tools' => true, 'chefconnect.payments.driver' => 'simulated']);
    }

    /** Olvida la sesión: la página de pago simulado es anónima. */
    private function signOut(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_pago_simulado_de_punta_a_punta_solicitud_aceptacion_pago_y_reserva_confirmada(): void
    {
        $this->enableDevTools();

        $this->signIn('diner');
        $folio = (string) $this->postJson('/api/v1/bookings', $this->bookingBody())->assertCreated()->json('data.folio');
        $this->signIn('ally');
        $this->postJson("/api/v1/bookings/{$folio}/accept")->assertOk();
        $this->signIn('diner');
        $this->getJson("/api/v1/bookings/{$folio}")
            ->assertOk()
            ->assertJsonPath('data.view.booking.status', 'accepted')
            ->assertJsonPath('data.view.booking.checkoutUrl', "http://localhost:3000/dev/checkout/{$folio}");

        $this->signOut();
        $this->getJson("/api/v1/dev/checkout/{$folio}")
            ->assertOk()
            ->assertJsonPath('data.booking.folio', $folio)
            ->assertJsonPath('data.booking.total', 780_000)
            ->assertJsonPath('data.package.name.es', 'Paquete VIP');
        $this->postJson("/api/v1/dev/checkout/{$folio}/pay", ['outcome' => 'approved'])
            ->assertOk()
            ->assertExactJson(['data' => ['outcome' => 'confirmed', 'paymentId' => "SIM-{$folio}-1"]]);

        $this->signIn('diner');
        $this->getJson("/api/v1/bookings/{$folio}")
            ->assertOk()
            ->assertJsonPath('data.view.booking.status', 'confirmed')
            ->assertJsonPath('data.view.booking.checkoutUrl', null);
        $payment = DB::table('payments')->where('provider_payment_id', "SIM-{$folio}-1")->first();
        $this->assertNotNull($payment);
        $this->assertSame('simulated', $payment->provider);
        $this->assertSame(780_000, (int) $payment->amount_cents);
        $this->assertContains('paymentConfirmed', $this->fakes->notifier->types());
    }

    public function test_un_pago_rechazado_no_confirma_la_reserva(): void
    {
        $this->enableDevTools();
        $created = $this->submitAndAccept();

        $this->postJson("/api/v1/dev/checkout/{$created->folio}/pay", ['outcome' => 'rejected'])
            ->assertOk()
            ->assertJsonPath('data.outcome', 'ignored');

        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());

        // Después lo intenta de nuevo y sí paga (otro pago de la pasarela).
        $this->postJson("/api/v1/dev/checkout/{$created->folio}/pay", ['outcome' => 'approved'])
            ->assertOk()
            ->assertExactJson(['data' => ['outcome' => 'confirmed', 'paymentId' => "SIM-{$created->folio}-2"]]);
        $this->assertSame(BookingStatus::Confirmed, $this->booking($created->bookingId)->status());
    }

    public function test_un_folio_inexistente_o_un_resultado_invalido(): void
    {
        $this->enableDevTools();
        $created = $this->submitAndAccept();

        $this->getJson('/api/v1/dev/checkout/CCMX-NOEXISTE')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->postJson('/api/v1/dev/checkout/CCMX-NOEXISTE/pay', ['outcome' => 'approved'])->assertNotFound();
        $this->postJson("/api/v1/dev/checkout/{$created->folio}/pay", ['outcome' => 'quizas'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
    }

    public function test_fuera_de_desarrollo_no_existe(): void
    {
        $created = $this->submitAndAccept();
        config(['chefconnect.dev_tools' => true, 'chefconnect.payments.driver' => 'simulated']);
        // APP_ENV=testing (el de phpunit.xml).

        $this->getJson("/api/v1/dev/checkout/{$created->folio}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->postJson("/api/v1/dev/checkout/{$created->folio}/pay", ['outcome' => 'approved'])->assertNotFound();

        $this->app->detectEnvironment(static fn (): string => 'local');
        config(['chefconnect.dev_tools' => false]);
        $this->postJson("/api/v1/dev/checkout/{$created->folio}/pay", ['outcome' => 'approved'])->assertNotFound();

        config(['chefconnect.dev_tools' => true, 'chefconnect.payments.driver' => 'mercadopago']);
        $this->getJson("/api/v1/dev/checkout/{$created->folio}")->assertNotFound();

        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
    }
}
