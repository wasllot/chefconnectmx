<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Seo;

use App\Domain\Seo\Redirects\RedirectEngine;
use App\Domain\Seo\Redirects\RedirectHop;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectOrigin;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Seo\Redirects\RedirectRules;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RedirectEngineTest extends TestCase
{
    private static function rule(string $id, string $source, string $target, RedirectMatchType $type = RedirectMatchType::Exact, int $status = 301, bool $active = true): RedirectRule
    {
        $now = new DateTimeImmutable('2027-01-10T18:00:00Z');

        return new RedirectRule($id, $source, $type, $target, $status, true, $active, RedirectOrigin::Manual, null, 0, null, null, null, $now, $now);
    }

    /** @param  list<RedirectHop>  $chain */
    private static function path(array $chain): string
    {
        return implode(' → ', [$chain[0]->from, ...array_map(static fn (RedirectHop $h): string => $h->to, $chain)]);
    }

    #[Test]
    public function exacta_gana_a_prefijo_y_el_prefijo_mas_largo_gana(): void
    {
        $engine = new RedirectEngine([
            self::rule('r', '^/blog/(\d+)$', '/es/notas/$1', RedirectMatchType::Regex),
            self::rule('p1', '/blog', '/es/blog', RedirectMatchType::Prefix),
            self::rule('p2', '/blog/viejo', '/es/archivo', RedirectMatchType::Prefix),
            self::rule('e', '/blog/viejo/especial', '/es/especial'),
        ]);

        $this->assertSame('/es/especial', $engine->match('/blog/viejo/especial')?->to);
        $this->assertSame('/es/archivo/x', $engine->match('/blog/viejo/x')?->to);
        $this->assertSame('/es/blog/123', $engine->match('/Blog/123/')?->to);
        $this->assertNull($engine->match('/blogger'));
    }

    #[Test]
    public function las_expresiones_usan_grupos_y_las_inactivas_no_cuentan(): void
    {
        $engine = new RedirectEngine([
            self::rule('r', '^/(chefs|our-chefs)/([a-z-]+)$', '/es/chef/$2', RedirectMatchType::Regex),
            self::rule('off', '/apagada', '/es', active: false),
        ]);

        $this->assertSame('/es/chef/ana-lopez', $engine->match('/our-chefs/ana-lopez')?->to);
        $this->assertNull($engine->match('/apagada'));
    }

    #[Test]
    public function sigue_cadenas_hasta_el_destino_final(): void
    {
        $engine = new RedirectEngine([self::rule('a', '/a', '/b'), self::rule('b', '/b', '/c'), self::rule('c', '/c', 'https://externo.com/x')]);
        $trace = $engine->trace('/a');

        $this->assertFalse($trace->loop);
        $this->assertTrue($trace->isChain());
        $this->assertSame('/a → /b → /c → https://externo.com/x', self::path($trace->chain));
    }

    #[Test]
    public function un_destino_absoluto_a_un_host_propio_se_sigue_como_ruta(): void
    {
        $engine = new RedirectEngine([self::rule('a', '/a', 'https://chefconnectmx.com/b'), self::rule('b', '/b', '/a')], ['chefconnectmx.com']);

        $this->assertTrue($engine->trace('/a')->loop);
    }

    #[Test]
    public function detecta_bucles_antes_de_guardar(): void
    {
        $engine = new RedirectEngine([self::rule('a', '/a', '/b'), self::rule('b', '/b', '/c')]);

        $this->assertTrue($engine->createsLoop(self::rule('c', '/c', '/a')));
        $this->assertTrue($engine->createsLoop(self::rule('x', '/x', '/x')));
        $this->assertFalse($engine->createsLoop(self::rule('c', '/c', '/d')));
        // Un prefijo que redirige dentro de sí mismo crece sin fin.
        $this->assertTrue($engine->createsLoop(self::rule('p', '/docs', '/docs/v2', RedirectMatchType::Prefix)));
        // Una expresión cuyo destino vuelve a coincidir con ella misma.
        $this->assertTrue($engine->createsLoop(self::rule('r', '^/m(.*)$', '/m/x', RedirectMatchType::Regex)));
        // Reemplazar la regla `b` por otra que cierra el ciclo también se detecta.
        $this->assertTrue($engine->createsLoop(self::rule('b', '/b', '/a')));
        // Una inactiva o un 410 nunca forman bucles.
        $this->assertFalse($engine->createsLoop(self::rule('c', '/c', '/a', active: false)));
        $this->assertFalse($engine->createsLoop(self::rule('g', '/c', '', status: 410)));
    }

    #[Test]
    public function un_410_termina_la_cadena_sin_destino(): void
    {
        $trace = (new RedirectEngine([self::rule('g', '/borrada', '', status: 410)]))->trace('/borrada');

        $this->assertSame(410, $trace->chain[0]->status);
        $this->assertSame('', $trace->chain[0]->to);
        $this->assertFalse($trace->loop);
    }

    #[Test]
    public function normaliza_y_valida_origen_destino_y_codigo(): void
    {
        $this->assertSame('/our-chefs', RedirectRules::normalizePath(' /Our-Chefs/?utm=1#x '));
        $this->assertSame('/es/nosotros', RedirectRules::source('/ES/Nosotros/', RedirectMatchType::Exact)->unwrap());
        $this->assertSame('invalid_source', RedirectRules::source('/', RedirectMatchType::Prefix)->error()->details['reason']);
        $this->assertSame('invalid_source', RedirectRules::source('https://otro.com/x', RedirectMatchType::Exact)->error()->details['reason']);
        $this->assertSame('invalid_regex', RedirectRules::source('^/(abc', RedirectMatchType::Regex)->error()->details['reason']);
        $this->assertSame('/es/allies?type=chef', RedirectRules::target('/es/allies?type=chef', 301)->unwrap());
        $this->assertSame('', RedirectRules::target('/lo-que-sea', 410)->unwrap());
        $this->assertTrue(RedirectRules::target('javascript:alert(1)', 301)->isErr());
        $this->assertTrue(RedirectRules::target('//evil.com', 301)->isErr());
        $this->assertTrue(RedirectRules::target('', 302)->isErr());
        $this->assertTrue(RedirectRules::statusCode(303)->isErr());
        $this->assertSame('es', RedirectRules::localeOf('/es/nosotros', RedirectMatchType::Exact)?->value);
        $this->assertNull(RedirectRules::localeOf('/our-chefs', RedirectMatchType::Exact));
    }
}
