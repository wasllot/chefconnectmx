<?php

declare(strict_types=1);

namespace Tests\Feature\Dev;

use App\Infrastructure\Mail\Outbox;
use Tests\IntegrationTestCase;

/** `GET /api/v1/dev/outbox`: la bandeja de correos de desarrollo; fuera de desarrollo no existe (404). */
final class OutboxControllerTest extends IntegrationTestCase
{
    private function enableDevTools(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'local');
        config(['chefconnect.dev_tools' => true, 'chefconnect.payments.driver' => 'simulated']);
    }

    public function test_en_desarrollo_lista_los_correos_mas_recientes_primero(): void
    {
        $this->enableDevTools();
        $outbox = $this->app->make(Outbox::class);
        $outbox->store('valeria.moreno@example.test', 'Recibimos tu solicitud CCMX-1', "Hola Valeria,\n\n…", '<p>Hola</p>');
        $this->clock->advanceHours(2);
        $outbox->store('mariana.ortega@example.test', 'Nueva solicitud de reserva CCMX-1', 'Hola Mariana,', '<p>Hola Mariana</p>');

        $response = $this->getJson('/api/v1/dev/outbox');

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(2, $data);
        $this->assertSame(['id', 'to', 'subject', 'text', 'html', 'createdAt'], array_keys($data[0]));
        $this->assertSame('mariana.ortega@example.test', $data[0]['to']);
        $this->assertSame('Nueva solicitud de reserva CCMX-1', $data[0]['subject']);
        $this->assertSame('Hola Mariana,', $data[0]['text']);
        $this->assertSame('<p>Hola Mariana</p>', $data[0]['html']);
        $this->assertSame('2027-01-10T20:00:00.000Z', $data[0]['createdAt']);
        $this->assertIsInt($data[0]['id']);
        $this->assertSame('valeria.moreno@example.test', $data[1]['to']);
        $this->assertSame('2027-01-10T18:00:00.000Z', $data[1]['createdAt']);
    }

    public function test_devuelve_como_maximo_cien_correos(): void
    {
        $this->enableDevTools();
        $outbox = $this->app->make(Outbox::class);
        for ($i = 1; $i <= 105; $i++) {
            $outbox->store("persona{$i}@example.test", "Correo {$i}", 'texto', '<p>html</p>');
        }

        $data = $this->getJson('/api/v1/dev/outbox')->assertOk()->json('data');

        $this->assertCount(100, $data);
        $this->assertSame('Correo 105', $data[0]['subject']);
    }

    public function test_con_la_bandeja_vacia_responde_una_lista_vacia(): void
    {
        $this->enableDevTools();

        $this->getJson('/api/v1/dev/outbox')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_fuera_del_entorno_local_no_existe(): void
    {
        config(['chefconnect.dev_tools' => true, 'chefconnect.payments.driver' => 'simulated']);
        // APP_ENV=testing (el de phpunit.xml).
        $this->getJson('/api/v1/dev/outbox')->assertNotFound()->assertJsonPath('error.code', 'not_found');

        $this->app->detectEnvironment(static fn (): string => 'production');
        $this->getJson('/api/v1/dev/outbox')->assertNotFound();
    }

    public function test_sin_dev_tools_o_con_mercado_pago_no_existe(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'local');

        config(['chefconnect.dev_tools' => false, 'chefconnect.payments.driver' => 'simulated']);
        $this->getJson('/api/v1/dev/outbox')->assertNotFound();

        config(['chefconnect.dev_tools' => true, 'chefconnect.payments.driver' => 'mercadopago']);
        $this->getJson('/api/v1/dev/outbox')->assertNotFound();
    }
}
