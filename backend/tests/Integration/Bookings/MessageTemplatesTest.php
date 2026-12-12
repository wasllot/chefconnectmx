<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\UseCases\Bookings\DeleteMessageTemplate;
use App\Application\UseCases\Bookings\ListMessageTemplates;
use App\Application\UseCases\Bookings\SaveMessageTemplate;
use App\Application\UseCases\Bookings\SaveMessageTemplateInput;
use App\Domain\Booking\MessageTemplateDraft;
use App\Domain\Booking\RejectionCode;
use App\Domain\Shared\Result;

/** A-02: plantillas de mensaje del aliado para rechazar (guardar, editar, borrar; solo las propias). */
final class MessageTemplatesTest extends BookingTestCase
{
    /** @return Result<string> */
    private function save(string $actor, ?string $id, string $name, string $es = 'Ese día ya tengo evento.', string $en = ''): Result
    {
        return $this->make(SaveMessageTemplate::class)->execute(new SaveMessageTemplateInput(
            actor: $this->world->actors[$actor],
            templateId: $id,
            name: $name,
            reasonCode: RejectionCode::Unavailable,
            bodyEs: $es,
            bodyEn: $en,
        ));
    }

    public function test_el_aliado_guarda_edita_lista_y_borra_sus_plantillas(): void
    {
        $id = $this->save('ally', null, 'Agenda llena')->unwrap();
        $this->save('ally', null, 'Fuera de zona', 'No llego a esa zona.', "I can't reach that area.")->unwrap();

        $this->clock->advanceHours(1);
        $this->assertSame($id, $this->save('ally', $id, 'Agenda llena (boda)', 'Tengo una boda ese día.', 'I have a wedding that day.')->unwrap());

        $list = $this->make(ListMessageTemplates::class)->execute($this->world->actors['ally'])->unwrap();
        $this->assertSame(['Agenda llena (boda)', 'Fuera de zona'], array_map(static fn ($t) => $t->name, $list));
        $this->assertSame('I have a wedding that day.', $list[0]->body->en);
        $this->assertSame(RejectionCode::Unavailable, $list[0]->reasonCode);
        $this->assertSame('rejection', $list[0]->purpose);
        $this->assertGreaterThan($list[0]->createdAt, $list[0]->updatedAt);

        $this->assertSame('ok', self::code($this->make(DeleteMessageTemplate::class)->execute($this->world->actors['ally'], $id)));
        $this->assertCount(1, $this->make(ListMessageTemplates::class)->execute($this->world->actors['ally'])->unwrap());
    }

    public function test_la_plantilla_de_otro_aliado_no_existe_y_los_demas_roles_no_tienen_plantillas(): void
    {
        $id = $this->save('ally', null, 'Agenda llena')->unwrap();

        $this->assertSame('not_found', self::code($this->save('otherAlly', $id, 'Robada')));
        $this->assertSame('not_found', self::code($this->make(DeleteMessageTemplate::class)->execute($this->world->actors['otherAlly'], $id)));
        $this->assertSame([], $this->make(ListMessageTemplates::class)->execute($this->world->actors['otherAlly'])->unwrap());

        foreach (['diner', 'admin'] as $actor) {
            $this->assertSame('forbidden', self::code($this->make(ListMessageTemplates::class)->execute($this->world->actors[$actor])), $actor);
            $this->assertSame('forbidden', self::code($this->save($actor, null, 'X')), $actor);
        }
    }

    public function test_valida_la_plantilla_y_el_maximo_por_aliado(): void
    {
        $this->assertSame('validation_failed', self::code($this->save('ally', null, 'Vacía', ' ', '')));

        for ($n = 1; $n <= MessageTemplateDraft::LIMIT; $n++) {
            $this->save('ally', null, "Plantilla {$n}")->unwrap();
        }
        $over = $this->save('ally', null, 'Una más');
        $this->assertSame('validation_failed', self::code($over));
        $this->assertSame(['field' => 'templates', 'limit' => MessageTemplateDraft::LIMIT], $over->error()->details);
    }
}
