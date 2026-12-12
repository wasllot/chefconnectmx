<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Http\Presenters\Json;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Integration\Bookings\BookingTestCase;

/**
 * Base de las pruebas HTTP de reservas y pagos (`/api/v1/bookings…`, `/admin/bookings`, `/admin/refunds/{id}/execute`,
 * `/webhooks/mercadopago`): MySQL real, Sanctum real y los dobles de lo externo de `BookingTestCase`.
 */
abstract class BookingApiTestCase extends BookingTestCase
{
    /** Instante ISO‑8601 UTC con milisegundos y `Z` (como `Date.toISOString()`). */
    protected const ISO_INSTANT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/';

    /** Abre sesión (token de Sanctum) como una persona del escenario: diner, otherDiner, ally, otherAlly o admin. */
    protected function signIn(string $who): void
    {
        $id = match ($who) {
            'diner' => $this->world->dinerId,
            'otherDiner' => $this->world->otherDinerId,
            'ally' => $this->world->allyUserId,
            'otherAlly' => $this->world->otherAllyUserId,
            'admin' => $this->world->adminId,
        };
        Sanctum::actingAs(User::query()->findOrFail($id));
    }

    /**
     * Abre sesión como una cuenta de editor (contenido y SEO, sin acceso a reservas ni dinero). No se guarda en la base: el
     * token de Sanctum solo necesita el id y el rol, y así la prueba no depende de la migración que admite el rol `editor`.
     */
    protected function signInAsEditor(): void
    {
        $editor = new User;
        $editor->forceFill([
            'id' => '00000000-0000-4000-9000-000000000006',
            'role' => 'editor',
            'full_name' => 'Editora del sitio',
            'email' => 'editora@example.test',
        ]);
        Sanctum::actingAs($editor);
    }

    /**
     * Cuerpo válido de `POST /bookings` (la misma solicitud por defecto que `validRequest()`, ya en JSON).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function bookingBody(array $overrides = []): array
    {
        return [...[
            'allyId' => $this->world->allyId,
            'packageId' => $this->world->packageId,
            'zoneId' => $this->world->zoneId,
            'startsAt' => Json::date($this->localAt(30)),
            'address' => 'Calle del Mar 12, Sayulita',
            'guests' => 6,
            'selections' => [
                ['courseId' => $this->world->mainCourseId, 'dishId' => $this->world->mainDishIds[0]],
                ['courseId' => $this->world->dessertCourseId, 'dishId' => $this->world->dessertDishIds[1]],
            ],
            'dietaryRestrictions' => null,
            'hasHealthRestrictions' => false,
            'healthConsent' => false,
            'notes' => null,
            'invoice' => null,
            'acceptedTerms' => true,
        ], ...$overrides];
    }
}
