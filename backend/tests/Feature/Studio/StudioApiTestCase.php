<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\Integration\Studio\StudioTestCase;

/**
 * Base de las pruebas HTTP del panel del aliado (`/api/v1/ally/*`): MySQL real, Sanctum y los dobles de lo externo. Diego es el
 * aliado nuevo (aprobado, sin publicar y sin paquetes); Mariana, la aliada con el paquete VIP; Valeria, una comensal.
 */
abstract class StudioApiTestCase extends StudioTestCase
{
    protected const API = '/api/v1/ally';

    /**
     * Las siguientes peticiones van con la sesión de esa cuenta. Antes se olvida la anterior: en las pruebas la aplicación es la
     * misma entre peticiones y el guardia la recordaría (en producción cada petición empieza de cero).
     */
    protected function actingAsUser(string $userId): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::query()->findOrFail($userId));
    }

    protected function asDiego(): void
    {
        $this->actingAsUser($this->world->otherAllyUserId);
    }

    protected function asMariana(): void
    {
        $this->actingAsUser($this->world->allyUserId);
    }

    protected function asDiner(): void
    {
        $this->actingAsUser($this->world->dinerId);
    }

    /** @param  TestResponse<Response>  $response */
    protected function assertApiError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('error.code', $code);
        $this->assertIsString($response->json('error.message'));
        $this->assertIsArray($response->json('error.details'));
    }

    /**
     * Cuerpo válido de `PATCH /ally/profile` (los campos de `UpdateAllyProfileInput`, sin `actor`).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function profileBody(array $overrides = []): array
    {
        return [
            'sourceLocale' => 'es',
            'headline' => ['es' => 'Coctelería de autor', 'en' => ''],
            'bio' => ['es' => self::words(90), 'en' => ''],
            'languages' => ['Español', 'English'],
            'transport' => 'Auto propio',
            'certifications' => null,
            'specialConditions' => null,
            'maxEventsPerWeek' => 3,
            'zoneIds' => [$this->world->zoneId],
            'cuisineIds' => [],
            ...$overrides,
        ];
    }

    /**
     * Cuerpo válido de `POST /ally/dishes`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected static function dishBody(array $overrides = []): array
    {
        return [
            'sourceLocale' => 'es',
            'dishId' => null,
            'category' => 'main',
            'name' => ['es' => 'Pescado zarandeado', 'en' => ''],
            'description' => ['es' => '', 'en' => ''],
            ...$overrides,
        ];
    }

    /**
     * Cuerpo válido de `PUT /ally/packages` (entrada incluida y "elige 1 de 2" platos fuertes, de 2 a 8 personas).
     *
     * @param  list<string>  $dishIds
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected static function packageBody(array $dishIds, array $overrides = []): array
    {
        return [
            'sourceLocale' => 'es',
            'packageId' => null,
            'name' => ['es' => 'Paquete clásico', 'en' => ''],
            'description' => ['es' => 'Tres tiempos', 'en' => ''],
            'pairing' => ['es' => '', 'en' => ''],
            'includedEquipment' => ['es' => 'Equipo y montaje', 'en' => ''],
            'durationMinutes' => 180,
            'minGuests' => 2,
            'maxGuests' => 8,
            'courses' => [
                ['name' => ['es' => 'Entrada', 'en' => ''], 'mode' => 'all_included', 'chooseCount' => null, 'dishIds' => [$dishIds[0]]],
                ['name' => ['es' => 'Plato fuerte', 'en' => ''], 'mode' => 'choose_n', 'chooseCount' => 1, 'dishIds' => [$dishIds[1], $dishIds[2]]],
            ],
            'tiers' => [
                ['minGuests' => 2, 'maxGuests' => 4, 'priceCents' => 150_000],
                ['minGuests' => 5, 'maxGuests' => 8, 'priceCents' => 130_000],
            ],
            ...$overrides,
        ];
    }
}
