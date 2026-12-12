<?php

declare(strict_types=1);

namespace Tests\Feature\BackOffice;

use App\Application\Ports\PaymentRepository;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Claims\OpenClaim;
use App\Application\UseCases\Claims\OpenClaimInput;
use App\Application\UseCases\Moderation\SubmitAllyApplication;
use App\Application\UseCases\Moderation\SubmitAllyApplicationInput;
use App\Application\UseCases\Reviews\SubmitReview;
use App\Application\UseCases\Reviews\SubmitReviewInput;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\MexicoTime;
use Illuminate\Support\Facades\DB;

/** Acciones del panel (escrituras): la autorización la decide cada caso de uso y la API responde con su código. */
final class AdminActionsEndpointsTest extends BackOfficeApiTestCase
{
    private function applyAsThomas(): string
    {
        $files = [];
        foreach (AllyDocumentType::cases() as $type) {
            $files[$type->value] = new UploadedFile("{$type->value}.pdf", 'x', $type === AllyDocumentType::ProfessionalPhoto ? "\x89PNG\r\n\x1a\n" : '%PDF-1.4');
        }

        return $this->service(SubmitAllyApplication::class)->execute(new SubmitAllyApplicationInput(
            actor: $this->world->actors['otherDiner'],
            type: AllyType::Mixologist,
            displayName: 'Thomas Reed Cocteles',
            yearsOfExperience: 5,
            languages: [],
            transport: null,
            certifications: null,
            curp: 'HEGG560427MVZRRL04',
            rfc: 'GODE561231GR8',
            files: $files,
        ))->unwrap();
    }

    // ---- solicitudes y moderación de aliados ----------------------------------------------------

    public function test_aprueba_una_solicitud_y_el_usuario_pasa_a_ser_aliado(): void
    {
        $allyId = $this->applyAsThomas();
        $url = self::API."/admin/applications/{$allyId}/review";

        $this->assertApiError($this->actingAsWorld('diner')->postJson($url, ['decision' => 'approve', 'note' => null]), 403, 'forbidden');
        $this->actingAsWorld('admin')->postJson($url, ['decision' => 'approve', 'note' => null])
            ->assertOk()
            ->assertExactJson(['data' => null]);

        $this->assertSame('approved', DB::table('ally_profiles')->where('id', $allyId)->value('status'));
        $this->assertSame('ally', DB::table('users')->where('id', $this->world->otherDinerId)->value('role'));
        $this->assertApiError($this->actingAsWorld('admin')->postJson($url, ['decision' => 'approve', 'note' => null]), 422, 'invalid_transition');
    }

    public function test_rechazar_exige_motivo_y_lo_guarda(): void
    {
        $allyId = $this->applyAsThomas();
        $url = self::API."/admin/applications/{$allyId}/review";

        $this->assertApiError($this->actingAsWorld('admin')->postJson($url, ['decision' => 'reject', 'note' => null]), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('admin')->postJson($url, ['decision' => 'borrar', 'note' => 'x']), 422, 'validation_failed');
        $this->actingAsWorld('admin')->postJson($url, ['decision' => 'reject', 'note' => 'El comprobante es ilegible'])->assertOk();

        $this->assertSame('El comprobante es ilegible', DB::table('ally_profiles')->where('id', $allyId)->value('review_note'));
        $this->assertApiError(
            $this->actingAsWorld('admin')->postJson(self::API.'/admin/applications/00000000-0000-4000-8000-0000000000dd/review', ['decision' => 'approve', 'note' => null]),
            404,
            'not_found',
        );
    }

    public function test_los_avisos_devuelven_cuantos_lleva_y_si_hubo_baja(): void
    {
        $url = self::API."/admin/allies/{$this->world->allyId}/warnings";

        $this->assertApiError($this->actingAsWorld('ally')->postJson($url, ['reason' => 'Pidió pago directo']), 403, 'forbidden');
        $this->assertApiError($this->actingAsWorld('admin')->postJson($url, ['reason' => 'x']), 422, 'validation_failed');
        $this->actingAsWorld('admin')->postJson($url, ['reason' => 'Pidió al cliente pagarle directo'])
            ->assertOk()
            ->assertExactJson(['data' => ['warnings' => 1, 'removed' => false]]);
        $this->actingAsWorld('admin')->postJson($url, ['reason' => 'Reincidió con otro cliente'])
            ->assertOk()
            ->assertExactJson(['data' => ['warnings' => 2, 'removed' => true]]);

        $this->assertSame('removed', DB::table('ally_profiles')->where('id', $this->world->allyId)->value('status'));
    }

    public function test_oculta_y_vuelve_a_mostrar_un_perfil(): void
    {
        $url = self::API."/admin/allies/{$this->world->allyId}/visibility";

        $this->assertApiError($this->actingAsWorld('ally')->postJson($url, ['visible' => false]), 403, 'forbidden');
        $this->assertApiError($this->actingAsWorld('admin')->postJson($url, ['visible' => 'quizá']), 422, 'validation_failed');
        $this->actingAsWorld('admin')->postJson($url, ['visible' => false])->assertOk()->assertExactJson(['data' => null]);
        $this->assertSame('hidden', DB::table('ally_profiles')->where('id', $this->world->allyId)->value('status'));
        $this->assertApiError($this->actingAsWorld('admin')->postJson($url, ['visible' => false]), 422, 'invalid_transition');
        $this->actingAsWorld('admin')->postJson($url, ['visible' => true])->assertOk()->assertExactJson(['data' => null]);
        $this->assertSame('approved', DB::table('ally_profiles')->where('id', $this->world->allyId)->value('status'));
    }

    // ---- reembolsos manuales y liquidaciones ----------------------------------------------------

    public function test_crea_un_reembolso_manual_en_centavos_y_responde_201(): void
    {
        ['bookingId' => $bookingId] = $this->completedBooking();
        $paymentId = $this->service(PaymentRepository::class)->findApprovedFor($bookingId)?->id;
        $body = ['bookingId' => $bookingId, 'paymentId' => $paymentId, 'amount' => 100_000, 'reason' => 'Servicio incompleto'];

        $this->assertApiError($this->actingAsWorld('diner')->postJson(self::API.'/admin/refunds', $body), 403, 'forbidden');
        $response = $this->actingAsWorld('admin')->postJson(self::API.'/admin/refunds', $body)->assertCreated();
        $refundId = (string) $response->json('data.refundId');
        $response->assertExactJson(['data' => ['refundId' => $refundId]]);
        $refund = DB::table('refunds')->where('id', $refundId)->first();
        $this->assertSame(100_000, (int) $refund?->amount_cents);
        $this->assertSame('pending', $refund?->status);

        $excess = $this->actingAsWorld('admin')->postJson(self::API.'/admin/refunds', ['amount' => 700_000] + $body);
        $this->assertApiError($excess, 422, 'refund_not_applicable');
        $excess->assertJsonPath('error.details', ['paidCents' => 780_000, 'requestedCents' => 100_000]);
        $this->assertApiError($this->actingAsWorld('admin')->postJson(self::API.'/admin/refunds', ['amount' => 0] + $body), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('admin')->postJson(self::API.'/admin/refunds', ['amount' => 10.5] + $body), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('admin')->postJson(self::API.'/admin/refunds', ['paymentId' => '00000000-0000-4000-8000-0000000000dd'] + $body), 404, 'not_found');
    }

    public function test_registra_una_liquidacion_y_devuelve_bruto_descuentos_y_neto_en_centavos(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->completedBooking();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $body = ['allyId' => $this->world->allyId, 'bookingIds' => [$bookingId], 'transferReference' => 'SPEI-998877', 'paidAt' => '2027-02-12T17:30:00.000Z'];

        $this->assertApiError($this->actingAsWorld('ally')->postJson(self::API.'/admin/payouts', $body), 403, 'forbidden');
        $this->assertApiError($this->actingAsWorld('admin')->postJson(self::API.'/admin/payouts', ['bookingIds' => []] + $body), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('admin')->postJson(self::API.'/admin/payouts', ['paidAt' => 'ayer'] + $body), 422, 'validation_failed');

        $response = $this->actingAsWorld('admin')->postJson(self::API.'/admin/payouts', $body)->assertOk();
        $payoutId = (string) $response->json('data.payoutId');
        $response->assertExactJson(['data' => ['payoutId' => $payoutId, 'gross' => 639_600, 'deductions' => 0, 'net' => 639_600]]);
        $this->assertSame('2027-02-12 17:30:00.000', DB::table('payouts')->where('id', $payoutId)->value('paid_at'));
        $this->assertSame('settled', $this->bookingStatus($bookingId));

        $this->assertApiError($this->actingAsWorld('admin')->postJson(self::API.'/admin/payouts', $body), 422, 'payout_not_due');
    }

    // ---- reclamaciones y reseñas ----------------------------------------------------------------

    public function test_resuelve_una_reclamacion(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));
        $claimId = $this->service(OpenClaim::class)->execute(new OpenClaimInput(
            $bookingId,
            $this->world->actors['diner'],
            ClaimType::Noncompliance,
            'La cena terminó antes de lo acordado.',
        ))->unwrap();
        $url = self::API."/admin/claims/{$claimId}/resolve";

        $this->assertApiError($this->actingAsWorld('ally')->postJson($url, ['resolution' => 'Todo en orden']), 403, 'forbidden');
        $this->actingAsWorld('admin')->postJson($url, ['resolution' => 'Sin incumplimiento comprobado'])
            ->assertOk()
            ->assertExactJson(['data' => null]);
        $this->assertSame('resolved', DB::table('claims')->where('id', $claimId)->value('status'));
        $this->assertApiError($this->actingAsWorld('admin')->postJson($url, ['resolution' => 'Otra vez']), 422, 'invalid_transition');
        $this->assertApiError(
            $this->actingAsWorld('admin')->postJson(self::API.'/admin/claims/00000000-0000-4000-8000-0000000000dd/resolve', ['resolution' => 'Nada']),
            404,
            'not_found',
        );
    }

    public function test_oculta_y_muestra_una_resena(): void
    {
        ['bookingId' => $bookingId] = $this->completedBooking();
        $this->service(SubmitReview::class)->execute(new SubmitReviewInput($bookingId, $this->world->actors['diner'], 1, 'Texto ofensivo'))->unwrap();
        $reviewId = (string) DB::table('reviews')->value('id');
        $url = self::API."/admin/reviews/{$reviewId}/moderate";

        $this->assertApiError($this->actingAsWorld('ally')->postJson($url, ['visible' => false]), 403, 'forbidden');
        $this->actingAsWorld('admin')->postJson($url, ['visible' => false])->assertOk()->assertExactJson(['data' => null]);
        $this->assertSame(0, (int) DB::table('reviews')->where('id', $reviewId)->value('visible'));
        $this->actingAsWorld('admin')->postJson($url, ['visible' => true])->assertOk();
        $this->assertSame(1, (int) DB::table('reviews')->where('id', $reviewId)->value('visible'));
        $this->assertApiError(
            $this->actingAsWorld('admin')->postJson(self::API.'/admin/reviews/00000000-0000-4000-8000-0000000000dd/moderate', ['visible' => true]),
            404,
            'not_found',
        );
    }

    public function test_las_acciones_exigen_sesion(): void
    {
        $id = '00000000-0000-4000-8000-0000000000dd';
        foreach ([
            "/admin/applications/{$id}/review",
            "/admin/allies/{$id}/warnings",
            "/admin/allies/{$id}/visibility",
            '/admin/refunds',
            "/admin/claims/{$id}/resolve",
            "/admin/reviews/{$id}/moderate",
            '/admin/payouts',
        ] as $path) {
            $this->assertApiError($this->asGuest()->postJson(self::API.$path, []), 401, 'unauthenticated');
        }
    }
}
