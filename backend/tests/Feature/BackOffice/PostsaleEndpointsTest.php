<?php

declare(strict_types=1);

namespace Tests\Feature\BackOffice;

use App\Domain\Shared\MexicoTime;
use Illuminate\Support\Facades\DB;

/** Postventa del comensal: `POST /bookings/{folio}/review` y `POST /bookings/{folio}/claims` (`{folio}` = folio o UUID). */
final class PostsaleEndpointsTest extends BackOfficeApiTestCase
{
    // ---- reseñas --------------------------------------------------------------------------------

    public function test_el_comensal_resena_por_folio_una_reserva_concluida(): void
    {
        ['folio' => $folio, 'bookingId' => $bookingId] = $this->completedBooking();

        $this->actingAsWorld('diner')
            ->postJson(self::API."/bookings/{$folio}/review", ['rating' => 5, 'comment' => '  Una noche perfecta  '])
            ->assertOk()
            ->assertExactJson(['data' => null]);

        $review = DB::table('reviews')->where('booking_id', $bookingId)->first();
        $this->assertSame(5, (int) $review?->rating);
        $this->assertSame('Una noche perfecta', $review?->comment);
        $this->assertSame($this->world->dinerId, $review?->reviewer_id);
    }

    public function test_tambien_acepta_el_uuid_de_la_reserva_y_un_comentario_nulo(): void
    {
        ['bookingId' => $bookingId] = $this->completedBooking();

        $this->actingAsWorld('diner')
            ->postJson(self::API."/bookings/{$bookingId}/review", ['rating' => 4, 'comment' => null])
            ->assertOk()
            ->assertExactJson(['data' => null]);

        $this->assertNull(DB::table('reviews')->where('booking_id', $bookingId)->value('comment'));
    }

    public function test_las_reglas_de_la_resena_responden_con_su_codigo(): void
    {
        ['folio' => $folio] = $this->completedBooking();
        $url = self::API."/bookings/{$folio}/review";

        $this->assertApiError($this->actingAsWorld('otherDiner')->postJson($url, ['rating' => 4, 'comment' => null]), 422, 'review_not_allowed');
        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['rating' => 6, 'comment' => null]), 422, 'invalid_rating');
        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['rating' => 4.5, 'comment' => null]), 422, 'invalid_rating');
        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['comment' => 'sin calificación']), 422, 'validation_failed');
        $this->actingAsWorld('diner')->postJson($url, ['rating' => 4, 'comment' => null])->assertOk();
        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['rating' => 5, 'comment' => null]), 422, 'review_not_allowed');
    }

    public function test_una_reserva_que_no_existe_es_404_y_sin_sesion_401(): void
    {
        $this->assertApiError($this->actingAsWorld('diner')->postJson(self::API.'/bookings/CCMX-NOEXISTE/review', ['rating' => 5, 'comment' => null]), 404, 'not_found');
        $this->assertApiError(
            $this->actingAsWorld('diner')->postJson(self::API.'/bookings/00000000-0000-4000-8000-0000000000dd/claims', ['type' => 'health', 'description' => 'Me sentí mal después de la cena.']),
            404,
            'not_found',
        );
        $this->assertApiError($this->asGuest()->postJson(self::API.'/bookings/CCMX-NOEXISTE/review', ['rating' => 5, 'comment' => null]), 401, 'unauthenticated');
        $this->assertApiError($this->asGuest()->postJson(self::API.'/bookings/CCMX-NOEXISTE/claims', ['type' => 'health', 'description' => 'x']), 401, 'unauthenticated');
    }

    // ---- reclamaciones --------------------------------------------------------------------------

    public function test_el_comensal_abre_una_reclamacion_por_folio_con_evidencia_y_responde_201(): void
    {
        ['folio' => $folio, 'bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));

        $response = $this->actingAsWorld('diner')->postJson(self::API."/bookings/{$folio}/claims", [
            'type' => 'noncompliance',
            'description' => 'La cena terminó antes de lo acordado.',
            'evidencePaths' => ['claims/foto-1.jpg', 'claims/foto-2.jpg'],
        ])->assertCreated();

        $claimId = (string) $response->json('data.claimId');
        $response->assertExactJson(['data' => ['claimId' => $claimId]]);
        $claim = DB::table('claims')->where('id', $claimId)->first();
        $this->assertSame($bookingId, $claim?->booking_id);
        $this->assertSame('open', $claim?->status);
        $this->assertSame(['claims/foto-1.jpg', 'claims/foto-2.jpg'], json_decode((string) $claim?->evidence_paths, true));
        $this->assertContains('claimOpened', $this->accountNotifier->types());
    }

    public function test_tambien_acepta_el_uuid_y_la_evidencia_es_opcional(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addHours($endsAt, 5));

        $response = $this->actingAsWorld('diner')->postJson(self::API."/bookings/{$bookingId}/claims", [
            'type' => 'health',
            'description' => 'Me sentí mal después de la cena.',
        ])->assertCreated();

        $this->assertSame('[]', DB::table('claims')->where('id', $response->json('data.claimId'))->value('evidence_paths'));
    }

    public function test_las_reglas_de_la_reclamacion_responden_con_su_codigo(): void
    {
        ['folio' => $folio, 'endsAt' => $endsAt] = $this->paidBooking();
        $url = self::API."/bookings/{$folio}/claims";
        $body = ['type' => 'noncompliance', 'description' => 'El aliado nunca llegó al evento.'];

        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, $body), 422, 'claim_window_closed'); // todavía no empieza
        $this->clock->set(MexicoTime::addMinutes($endsAt, 10));
        $this->assertApiError($this->actingAsWorld('ally')->postJson($url, $body), 403, 'forbidden');
        $this->assertApiError($this->actingAsWorld('otherDiner')->postJson($url, $body), 403, 'forbidden');
        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['description' => 'mal'] + $body), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['type' => 'retraso'] + $body), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['evidencePaths' => 'una-ruta'] + $body), 422, 'validation_failed');
        $this->assertSame(0, DB::table('claims')->count());
    }
}
