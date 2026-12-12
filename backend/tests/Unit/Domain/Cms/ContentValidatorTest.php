<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\BlockCatalog;
use App\Domain\Cms\ContentLimits;
use App\Domain\Cms\ContentValidator;
use App\Domain\Cms\GlobalKey;
use App\Domain\Shared\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContentValidatorTest extends TestCase
{
    private static function validator(?ContentLimits $limits = null): ContentValidator
    {
        return new ContentValidator(
            new BlockCatalog(
                ['Hero', 'RichText', 'Faq', 'Cards', 'Embed', 'Divider'],
                ['RichText' => ['body'], 'Faq' => ['items[].answer']],
                ['www.youtube-nocookie.com', 'www.google.com'],
            ),
            $limits ?? new ContentLimits,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @param  array<string, mixed>  $zones
     * @return array<string, mixed>
     */
    public static function envelope(array $content, array $zones = []): array
    {
        return [
            'schema' => 1,
            'puck' => ['root' => ['props' => ['title' => 'Nosotros']], 'content' => $content, 'zones' => $zones],
            'editor' => ['puck' => '0.24.2'],
        ];
    }

    /** @param  array<string, mixed>  $props */
    private static function block(string $type, array $props = []): array
    {
        return ['type' => $type, 'props' => ['id' => $type.'-'.substr(md5(serialize($props)), 0, 6)] + $props];
    }

    /** @param  Result<mixed>  $result */
    private function assertRule(Result $result, string $rule): void
    {
        $this->assertTrue($result->isErr(), 'Se esperaba un error');
        $this->assertSame('validation_failed', $result->error()->errorCode->value);
        $this->assertSame('invalid_content', $result->error()->details['reason']);
        $this->assertContains($rule, array_column($result->error()->details['issues'], 'rule'));
    }

    #[Test]
    public function acepta_un_sobre_valido_y_conserva_su_contenido(): void
    {
        $result = self::validator()->validatePage(self::envelope([
            self::block('Hero', ['heading' => 'Chefs privados', 'ctaHref' => '/allies', 'image' => ['mediaId' => 'm-1']]),
            self::block('RichText', ['body' => '<p>Hola <a href="https://chefconnectmx.com">aquí</a></p>']),
        ]));

        $this->assertTrue($result->isOk());
        $content = $result->value();
        $this->assertSame(1, $content->schema());
        $this->assertSame('Nosotros', $content->title());
        $this->assertCount(2, $content->components());
    }

    #[Test]
    public function acepta_objetos_vacios_decodificados_como_listas(): void
    {
        $result = self::validator()->validatePage(['schema' => 1, 'puck' => ['root' => ['props' => []], 'content' => [], 'zones' => []], 'editor' => []]);

        $this->assertTrue($result->isOk());
        $this->assertSame('{"schema":1,"puck":{"root":{"props":{}},"content":[],"zones":{}},"editor":{}}', $result->value()->toJson());
    }

    #[Test]
    public function rechaza_lo_que_no_es_un_sobre(): void
    {
        $this->assertRule(self::validator()->validatePage('hola'), 'invalid_envelope');
        $this->assertRule(self::validator()->validatePage([1, 2]), 'invalid_envelope');
        $this->assertRule(self::validator()->validatePage(['schema' => 1]), 'invalid_envelope');
        $this->assertRule(self::validator()->validatePage(['schema' => 2] + self::envelope([])), 'unsupported_schema');
        $this->assertRule(self::validator()->validatePage(self::envelope([]) + ['script' => 'x']), 'unknown_key');
    }

    #[Test]
    public function rechaza_un_contenido_de_mas_de_512_kb(): void
    {
        $big = str_repeat('a', 4000);
        $blocks = [];
        for ($i = 0; $i < 140; $i++) {
            $blocks[] = ['type' => 'Divider', 'props' => ['id' => "d{$i}", 'note' => $big]];
        }

        $this->assertRule(self::validator()->validatePage(self::envelope($blocks)), 'too_large');
    }

    #[Test]
    public function rechaza_mas_de_600_bloques(): void
    {
        $blocks = array_map(static fn (int $i): array => ['type' => 'Divider', 'props' => ['id' => "d{$i}"]], range(1, 601));

        $this->assertRule(self::validator()->validatePage(self::envelope($blocks)), 'too_many_blocks');
        $this->assertTrue(self::validator()->validatePage(self::envelope(array_slice($blocks, 0, 600)))->isOk());
    }

    #[Test]
    public function rechaza_bloques_anidados_mas_de_8_niveles(): void
    {
        $nest = static function (int $levels) use (&$nest): array {
            return ['type' => 'Cards', 'props' => ['id' => "c{$levels}", 'items' => $levels > 1 ? [$nest($levels - 1)] : []]];
        };

        $this->assertTrue(self::validator()->validatePage(self::envelope([$nest(8)]))->isOk());
        $this->assertRule(self::validator()->validatePage(self::envelope([$nest(9)])), 'too_deep');
    }

    #[Test]
    public function la_profundidad_de_las_zonas_cuenta_desde_su_bloque_padre(): void
    {
        $limits = new ContentLimits(maxDepth: 2);
        $content = [['type' => 'Cards', 'props' => ['id' => 'padre']]];

        $this->assertTrue(self::validator($limits)->validatePage(self::envelope($content, ['padre:col' => [self::block('Divider')]]))->isOk());
        $this->assertRule(
            self::validator($limits)->validatePage(self::envelope($content, [
                'padre:col' => [['type' => 'Cards', 'props' => ['id' => 'hijo']]],
                'hijo:col' => [self::block('Divider')],
            ])),
            'too_deep',
        );
    }

    #[Test]
    public function rechaza_tipos_que_no_estan_en_el_catalogo(): void
    {
        $this->assertRule(self::validator()->validatePage(self::envelope([self::block('HtmlLibre', ['html' => '<script>'])])), 'type_not_allowed');
        $this->assertRule(self::validator()->validatePage(self::envelope([['props' => []]])), 'invalid_block');
    }

    /** @return array<string, array{string}> */
    public static function unsafeUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'javascript con espacios' => [" \tjavascript:alert(1)"],
            'data' => ['data:text/html;base64,AAAA'],
            'http' => ['http://inseguro.com'],
            'relativo al protocolo' => ['//evil.com/x'],
            'barra invertida' => ['/\\evil.com'],
            'ftp' => ['ftp://archivos.com'],
        ];
    }

    #[Test]
    #[DataProvider('unsafeUrls')]
    public function rechaza_urls_inseguras_en_campos_de_enlace(string $url): void
    {
        $this->assertRule(self::validator()->validatePage(self::envelope([self::block('Hero', ['ctaHref' => $url])])), 'unsafe_url');
    }

    /** @return array<string, array{string}> */
    public static function safeUrls(): array
    {
        return [
            'https' => ['https://chefconnectmx.com/es/allies'],
            'mailto' => ['mailto:ayuda@chefconnectmx.com'],
            'tel' => ['tel:+52 322 123 4567'],
            'relativa' => ['/es/how-it-works'],
            'ancla' => ['#faq'],
            'query' => ['?type=chef'],
            'vacía' => [''],
        ];
    }

    #[Test]
    #[DataProvider('safeUrls')]
    public function acepta_https_mailto_tel_y_rutas_relativas(string $url): void
    {
        $this->assertTrue(self::validator()->validatePage(self::envelope([self::block('Hero', ['link' => ['href' => $url], 'ctaUrl' => $url])]))->isOk());
    }

    #[Test]
    public function un_esquema_peligroso_se_rechaza_en_cualquier_texto_plano(): void
    {
        $this->assertRule(self::validator()->validatePage(self::envelope([self::block('Hero', ['heading' => 'javascript:alert(1)'])])), 'unsafe_url');
    }

    #[Test]
    public function incrustar_solo_admite_los_hosts_permitidos(): void
    {
        $this->assertTrue(self::validator()->validatePage(self::envelope([self::block('Embed', ['url' => 'https://www.youtube-nocookie.com/embed/abc'])]))->isOk());
        $this->assertRule(self::validator()->validatePage(self::envelope([self::block('Embed', ['url' => 'https://evil.com/embed'])])), 'embed_not_allowed');
        $this->assertRule(self::validator()->validatePage(self::envelope([self::block('Embed', ['url' => 'https://www.youtube.com/embed/abc'])])), 'embed_not_allowed');
    }

    #[Test]
    public function limita_la_longitud_de_textos_planos_y_enriquecidos(): void
    {
        $limits = new ContentLimits(maxStringLength: 10, maxRichTextLength: 30);

        $page = static fn (string $type, array $props): array => self::envelope([['type' => $type, 'props' => ['id' => 'b1'] + $props]]);

        $this->assertRule(self::validator($limits)->validatePage($page('Hero', ['heading' => str_repeat('x', 11)])), 'too_long');
        $this->assertTrue(self::validator($limits)->validatePage($page('RichText', ['body' => str_repeat('x', 30)]))->isOk());
        $this->assertRule(self::validator($limits)->validatePage($page('RichText', ['body' => str_repeat('x', 31)])), 'too_long');
        // `items[].answer` del FAQ es texto enriquecido: su límite es el mayor.
        $this->assertTrue(self::validator($limits)->validatePage($page('Faq', ['items' => [['question' => 'q', 'answer' => str_repeat('x', 25)]]]))->isOk());
        $this->assertRule(self::validator($limits)->validatePage($page('Faq', ['items' => [['question' => str_repeat('x', 11), 'answer' => 'a']]])), 'too_long');
    }

    #[Test]
    public function el_html_del_texto_enriquecido_no_se_rechaza_porque_se_sanea_al_guardar(): void
    {
        $result = self::validator()->validatePage(self::envelope([self::block('RichText', ['body' => '<a href="javascript:alert(1)">x</a>'])]));

        $this->assertTrue($result->isOk());
    }

    #[Test]
    public function reporta_hasta_20_problemas_con_su_ruta(): void
    {
        $blocks = array_map(static fn (int $i): array => ['type' => 'Hero', 'props' => ['id' => "h{$i}", 'ctaHref' => 'javascript:x']], range(1, 30));
        $result = self::validator()->validatePage(self::envelope($blocks));

        $this->assertTrue($result->isErr());
        $this->assertCount(20, $result->error()->details['issues']);
        $this->assertSame('puck.content[0].props.ctaHref', $result->error()->details['issues'][0]['path']);
        $this->assertCount(20, $result->error()->details['fields']['content']);
    }

    #[Test]
    public function valida_componentes_de_bloques_reutilizables_y_globales(): void
    {
        $this->assertTrue(self::validator()->validateComponents([self::block('Hero')])->isOk());
        $this->assertTrue(self::validator()->validateComponents([])->isErr());
        $this->assertTrue(self::validator()->validateComponents([self::block('Nope')])->isErr());

        $this->assertTrue(self::validator()->validateGlobal(GlobalKey::Header, ['menu' => [['label' => 'Chefs', 'href' => '/allies']]])->isOk());
        $this->assertRule(self::validator()->validateGlobal(GlobalKey::Header, ['menu' => [['label' => 'X', 'href' => 'javascript:x']]]), 'unsafe_url');
        $this->assertRule(self::validator()->validateGlobal(GlobalKey::Footer, ['texto']), 'invalid_envelope');
    }
}
