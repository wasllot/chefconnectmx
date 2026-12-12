<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Review;

use App\Domain\Booking\BookingStatus;
use App\Domain\Review\ReviewPolicy;
use App\Domain\Shared\ErrorCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class ReviewPolicyTest extends TestCase
{
    // ---- calificaciones ----

    #[Test]
    public function acepta_enteros_de_1_a_5(): void
    {
        foreach ([1, 2, 3, 4, 5] as $n) {
            $this->assertTrue(ReviewPolicy::parseRating($n)->isOk());
            $this->assertSame($n, ReviewPolicy::parseRating($n)->unwrap());
        }
        // Un float entero llega así desde JSON y es válido (Number.isInteger(3))
        $this->assertSame(3, ReviewPolicy::parseRating(3.0)->unwrap());
    }

    #[Test]
    public function rechaza_valores_fuera_de_rango_o_no_enteros(): void
    {
        foreach ([0, 6, 3.5, -1, NAN] as $n) {
            $result = ReviewPolicy::parseRating($n);

            $this->assertTrue($result->isErr(), (string) $n);
            $this->assertSame(ErrorCode::InvalidRating, $result->error()->errorCode);
        }
        $this->assertSame('La calificación debe ser de 1 a 5', ReviewPolicy::parseRating(0)->error()->getMessage());
    }

    // ---- quién puede resenar ----

    #[Test]
    public function el_comensal_de_una_reserva_concluida_puede_resenar_una_sola_vez(): void
    {
        $this->assertTrue(ReviewPolicy::canReview(B::aBooking(['status' => BookingStatus::Completed]), B::DINER, false)->isOk());
        $this->assertTrue(ReviewPolicy::canReview(B::aBooking(['status' => BookingStatus::Settled]), B::DINER, false)->isOk());
        $this->assertTrue(ReviewPolicy::canReview(B::aBooking(['status' => BookingStatus::Completed]), B::DINER, true)->isErr());
    }

    #[Test]
    public function no_puede_resenar_si_la_reserva_no_concluyo_o_si_es_otro_usuario(): void
    {
        $stranger = 'otro-usuario';

        $this->assertTrue(ReviewPolicy::canReview(B::aBooking(['status' => BookingStatus::Confirmed]), B::DINER, false)->isErr());
        $this->assertTrue(ReviewPolicy::canReview(B::aBooking(['status' => BookingStatus::Cancelled]), B::DINER, false)->isErr());

        $result = ReviewPolicy::canReview(B::aBooking(['status' => BookingStatus::Completed]), $stranger, false);
        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::ReviewNotAllowed, $result->error()->errorCode);
    }

    // ---- nombre público del reseñador ----

    #[Test]
    public function el_nombre_publico_muestra_nombre_de_pila_e_inicial_del_apellido(): void
    {
        $this->assertSame('María L.', ReviewPolicy::publicReviewerName('María Fernanda González López'));
        $this->assertSame('john S.', ReviewPolicy::publicReviewerName('john smith'));
        $this->assertSame('Ana Ó.', ReviewPolicy::publicReviewerName('Ana óscar'));
    }

    #[Test]
    public function el_nombre_publico_maneja_nombres_de_una_sola_palabra_o_vacios(): void
    {
        $this->assertSame('Ana', ReviewPolicy::publicReviewerName('Ana'));
        $this->assertSame('—', ReviewPolicy::publicReviewerName('   '));
        $this->assertSame('—', ReviewPolicy::publicReviewerName(''));
    }
}
