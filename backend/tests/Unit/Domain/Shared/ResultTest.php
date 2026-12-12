<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Err;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\InvariantError;
use App\Domain\Shared\Ok;
use App\Domain\Shared\Result;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResultTest extends TestCase
{
    #[Test]
    public function ok_guarda_el_valor_y_se_lee_de_tres_formas(): void
    {
        $result = Result::ok(42);

        $this->assertInstanceOf(Ok::class, $result);
        $this->assertTrue($result->isOk());
        $this->assertFalse($result->isErr());
        $this->assertSame(42, $result->value());
        $this->assertSame(42, $result->value);
        $this->assertSame(42, $result->unwrap());
    }

    #[Test]
    public function ok_sin_argumentos_lleva_null(): void
    {
        $this->assertNull(Result::ok()->value());
    }

    #[Test]
    public function fail_construye_un_domain_error_con_codigo_mensaje_y_detalle(): void
    {
        $result = Result::fail(ErrorCode::LeadTimeTooShort, 'Falta anticipación', ['minimumHours' => 48]);

        $this->assertInstanceOf(Err::class, $result);
        $this->assertTrue($result->isErr());
        $this->assertFalse($result->isOk());
        $this->assertSame(ErrorCode::LeadTimeTooShort, $result->error()->errorCode);
        $this->assertSame('Falta anticipación', $result->error()->getMessage());
        $this->assertSame(['minimumHours' => 48], $result->error()->details);
        $this->assertSame($result->error(), $result->error);
    }

    #[Test]
    public function fail_sin_mensaje_usa_el_valor_del_codigo(): void
    {
        $this->assertSame('guests_out_of_range', Result::fail(ErrorCode::GuestsOutOfRange)->error()->getMessage());
        $this->assertSame([], Result::fail(ErrorCode::GuestsOutOfRange)->error()->details);
    }

    #[Test]
    public function err_envuelve_un_error_existente(): void
    {
        $error = new DomainError(ErrorCode::NotFound, 'No existe');

        $this->assertSame($error, Result::err($error)->error());
    }

    #[Test]
    public function leer_el_valor_de_un_err_o_el_error_de_un_ok_es_un_bug_y_lanza(): void
    {
        try {
            Result::fail(ErrorCode::Forbidden)->value();
            $this->fail('value() sobre un Err debe lanzar');
        } catch (InvariantError $e) {
            $this->assertSame(ErrorCode::InvariantViolation, $e->errorCode);
        }

        $this->expectException(InvariantError::class);
        Result::ok(1)->error();
    }

    #[Test]
    public function unwrap_de_un_err_lanza_el_domain_error_original(): void
    {
        $result = Result::fail(ErrorCode::SlotTaken, 'Ocupado');

        try {
            $result->unwrap();
            $this->fail('unwrap() sobre un Err debe lanzar');
        } catch (DomainError $e) {
            $this->assertSame($result->error(), $e);
            $this->assertSame(ErrorCode::SlotTaken, $e->errorCode);
        }
    }

    #[Test]
    public function map_transforma_un_ok_y_deja_pasar_un_err(): void
    {
        $this->assertSame(10, Result::ok(5)->map(static fn (int $n): int => $n * 2)->value());

        $failure = Result::fail(ErrorCode::NotFound);
        $mapped = $failure->map(static function (): never {
            throw new InvariantError('no debe ejecutarse');
        });
        $this->assertSame($failure, $mapped);
    }

    #[Test]
    public function el_error_de_dominio_tiene_codigo_propio_y_no_pisa_el_code_de_exception(): void
    {
        $error = new DomainError(ErrorCode::PaymentMismatch, null, ['expected' => 1]);

        $this->assertSame(ErrorCode::PaymentMismatch, $error->errorCode);
        $this->assertSame(0, $error->getCode());
        $this->assertSame('payment_mismatch', $error->getMessage());
        $this->assertSame(['expected' => 1], $error->details);
    }

    #[Test]
    public function una_violacion_de_invariante_lleva_el_codigo_invariant_violation(): void
    {
        $error = new InvariantError('Algo imposible', ['x' => 1]);

        $this->assertInstanceOf(DomainError::class, $error);
        $this->assertSame(ErrorCode::InvariantViolation, $error->errorCode);
        $this->assertSame('Algo imposible', $error->getMessage());
        $this->assertSame(['x' => 1], $error->details);
    }
}
