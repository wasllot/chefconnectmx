<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\MessageTemplateDraft;
use App\Domain\Booking\RejectionCode;
use App\Domain\Shared\ErrorCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Plantillas de mensaje del aliado (A-02) y el mensaje libre de un motivo de rechazo guardado. */
final class MessageTemplateDraftTest extends TestCase
{
    #[Test]
    public function valida_nombre_y_mensaje_en_algun_idioma(): void
    {
        $draft = MessageTemplateDraft::create('  Agenda llena ', RejectionCode::Unavailable, ' Ese día ya tengo evento. ', '')->unwrap();

        $this->assertSame('Agenda llena', $draft->name);
        $this->assertSame(RejectionCode::Unavailable, $draft->reasonCode);
        $this->assertSame('Ese día ya tengo evento.', $draft->body->es);
        $this->assertSame('', $draft->body->en);
    }

    #[Test]
    public function rechaza_nombre_vacio_o_largo_y_mensajes_vacios_o_largos(): void
    {
        $this->assertSame(['field' => 'name'], MessageTemplateDraft::create(' ', null, 'x', '')->error()->details);
        $this->assertSame(['field' => 'name'], MessageTemplateDraft::create(str_repeat('a', 81), null, 'x', '')->error()->details);
        $this->assertSame(['field' => 'body'], MessageTemplateDraft::create('Nombre', null, '  ', '')->error()->details);
        $this->assertSame(ErrorCode::ValidationFailed, MessageTemplateDraft::create('Nombre', null, str_repeat('é', 501), '')->error()->errorCode);
        $this->assertTrue(MessageTemplateDraft::create('Nombre', null, '', str_repeat('e', 500))->isOk());
    }

    #[Test]
    public function extrae_el_mensaje_libre_de_un_motivo_guardado(): void
    {
        $this->assertSame('Ese día ya tengo evento', RejectionCode::messageOf('unavailable: Ese día ya tengo evento'));
        $this->assertNull(RejectionCode::messageOf('location'));
        $this->assertNull(RejectionCode::messageOf('menu:   '));
        $this->assertNull(RejectionCode::messageOf(null));
        // Un motivo libre de antes (sin código) se muestra tal cual.
        $this->assertSame('No puedo ese día', RejectionCode::messageOf('No puedo ese día'));
    }
}
