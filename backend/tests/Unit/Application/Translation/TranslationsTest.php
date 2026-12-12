<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Translation;

use App\Application\Translation\TextFields;
use App\Application\Translation\Translations;
use App\Domain\Shared\InvariantError;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Unit\Application\Support\FakeTranslator;
use Tests\Unit\Application\Support\RecordingLogger;

final class TranslationsTest extends TestCase
{
    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger;
    }

    #[Test]
    public function traduce_solo_lo_que_el_aliado_dejo_vacio_en_el_otro_idioma(): void
    {
        $translator = new FakeTranslator;

        $result = Translations::complete(
            $translator,
            $this->logger,
            new TextFields([
                'bio' => new LocalizedText('Hola', ''),
                'headline' => new LocalizedText('Chef', 'Already written'),
                'empty' => new LocalizedText('', ''),
            ]),
            Locale::Es,
        );

        $this->assertEquals(new LocalizedText('Hola', 'EN:Hola'), $result->get('bio'));
        $this->assertEquals(new LocalizedText('Chef', 'Already written'), $result->get('headline'));
        $this->assertEquals(new LocalizedText('', ''), $result->get('empty'));
        $this->assertSame([['bio' => 'Hola']], $translator->calls); // una sola llamada con solo lo necesario
    }

    #[Test]
    public function puede_volver_a_traducir_lo_ya_traducido_y_funciona_desde_el_ingles(): void
    {
        $translator = new FakeTranslator(static fn (array $fields): array => array_map(static fn (string $text): string => "ES:{$text}", $fields));

        $result = Translations::complete(
            $translator,
            $this->logger,
            new TextFields(['bio' => new LocalizedText('viejo', 'new text')]),
            Locale::En,
            retranslate: true,
        );

        $this->assertEquals(new LocalizedText('ES:new text', 'new text'), $result->get('bio'));
        $this->assertSame([['bio' => 'new text']], $translator->calls);
    }

    #[Test]
    public function no_llama_al_traductor_si_no_hay_nada_que_traducir(): void
    {
        $translator = new FakeTranslator;
        $fields = new TextFields(['bio' => new LocalizedText('a', 'b')]);

        $result = Translations::complete($translator, $this->logger, $fields, Locale::Es);

        $this->assertCount(0, $translator->calls);
        $this->assertSame($fields, $result);
    }

    #[Test]
    public function si_la_traduccion_falla_conserva_lo_que_escribio_el_aliado_sin_romper(): void
    {
        $failing = new FakeTranslator(static fn (): array => throw new RuntimeException('API caída'));
        $input = new TextFields(['bio' => new LocalizedText('Hola', '')]);

        $result = Translations::complete($failing, $this->logger, $input, Locale::Es);

        $this->assertSame($input, $result);
        $this->assertCount(1, $this->logger->records);
        $this->assertSame('warning', $this->logger->records[0]['level']);
        $this->assertSame(['error' => 'API caída'], $this->logger->records[0]['context']);
    }

    #[Test]
    public function ignora_respuestas_parciales_del_traductor(): void
    {
        $translator = new FakeTranslator(static fn (): array => ['a' => 'EN:a']);

        $result = Translations::complete(
            $translator,
            $this->logger,
            new TextFields(['a' => new LocalizedText('a', ''), 'b' => new LocalizedText('b', '')]),
            Locale::Es,
        );

        $this->assertSame('EN:a', $result->get('a')->en);
        $this->assertSame('', $result->get('b')->en);
    }

    #[Test]
    public function recorta_los_textos_y_descarta_traducciones_en_blanco(): void
    {
        $translator = new FakeTranslator(static fn (): array => ['a' => '  traducido  ', 'b' => "  \n "]);

        $result = Translations::complete(
            $translator,
            $this->logger,
            new TextFields(['a' => new LocalizedText('  hola  ', ' '), 'b' => new LocalizedText('adios', '')]),
            Locale::Es,
        );

        $this->assertSame([['a' => 'hola', 'b' => 'adios']], $translator->calls); // lo enviado va recortado
        $this->assertSame('traducido', $result->get('a')->en);
        $this->assertSame('', $result->get('b')->en);
        $this->assertSame('  hola  ', $result->get('a')->es); // el texto original del aliado no se toca
    }

    #[Test]
    public function text_fields_pedir_un_campo_inexistente_es_un_bug(): void
    {
        $fields = new TextFields(['bio' => new LocalizedText('a', 'b')]);

        $this->assertSame(['bio'], array_keys($fields->all()));
        $this->expectException(InvariantError::class);
        $fields->get('nope');
    }
}
