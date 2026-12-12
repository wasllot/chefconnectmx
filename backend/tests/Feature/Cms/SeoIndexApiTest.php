<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/** `GET /seo/index`: índice de entidades para el sitemap del front, en una sola llamada y con la misma regla que `resolve`. */
final class SeoIndexApiTest extends CmsApiTestCase
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private static function entry(array $items, string $type, string $slug): array
    {
        foreach ($items as $item) {
            if ($item['entityType'] === $type && $item['slug'] === $slug) {
                return $item;
            }
        }
        self::fail("No está en el índice: {$type} {$slug}");
    }

    /** @return list<array<string, mixed>> */
    private function index(): array
    {
        $items = $this->as(null)->getJson(self::API.'/seo/index')->assertOk()->json('data.items');
        $this->assertIsArray($items);

        /** @var list<array<string, mixed>> $items */
        return $items;
    }

    #[Test]
    public function lista_aliados_publicados_zonas_ocasiones_y_el_listado_con_rutas_por_idioma(): void
    {
        $response = $this->as(null)->getJson(self::API.'/seo/index')->assertOk();
        $this->assertNotNull($response->headers->get('ETag'));
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $etag = (string) $response->headers->get('ETag');
        $this->getJson(self::API.'/seo/index', ['If-None-Match' => $etag])->assertStatus(304);

        $items = $this->index();
        $ally = self::entry($items, 'ally', 'mariana-ortega');
        $this->assertSame(['entityType', 'entityId', 'slug', 'allyType', 'paths', 'sitemap', 'updatedAt'], array_keys($ally));
        $this->assertSame($this->world->allyId, $ally['entityId']);
        $this->assertSame('chef', $ally['allyType']);
        $this->assertSame(['es' => '/chef/mariana-ortega', 'en' => '/chef/mariana-ortega'], $ally['paths']);
        $this->assertSame(['es' => true, 'en' => true], $ally['sitemap']);
        $this->assertIsString($ally['updatedAt']);

        $zone = self::entry($items, 'zone', 'sayulita');
        $this->assertSame($this->world->zoneId, $zone['entityId']);
        $this->assertNull($zone['allyType']);
        $this->assertNull($zone['updatedAt']);
        $this->assertSame(['es' => '/zones/sayulita', 'en' => '/zones/sayulita'], $zone['paths']);

        $occasions = array_values(array_filter($items, static fn (array $item): bool => $item['entityType'] === 'occasion'));
        $this->assertCount(count((array) config('cms.occasions')), $occasions);
        $this->assertSame('christmas', self::entry($items, 'occasion', 'christmas')['entityId']);
        $listing = $items[count($items) - 1];
        $this->assertSame(['listing', 'allies', ['es' => '/allies', 'en' => '/allies']], [$listing['entityType'], $listing['entityId'], $listing['paths']]);

        // Un aliado despublicado (u oculto) sale del índice.
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['published_at' => null]);
        $this->assertSame([], array_values(array_filter($this->index(), static fn (array $item): bool => $item['slug'] === 'diego-salazar')));
    }

    #[Test]
    public function marca_por_idioma_lo_que_no_va_al_sitemap_igual_que_resolve(): void
    {
        $zoneId = $this->world->zoneId;
        $this->as($this->editor)->putJson(self::API."/admin/seo/meta/zone/{$zoneId}?locale=es", ['robotsIndex' => false])->assertOk();
        $this->putJson(self::API."/admin/seo/meta/zone/{$zoneId}?locale=en", ['sitemapInclude' => false])->assertOk();
        // La plantilla manda donde no hay metadatos propios: ocasiones en inglés sin indexar.
        $this->as($this->admin)->putJson(self::API.'/admin/seo/templates', ['templates' => [[
            'entityType' => 'occasion', 'locale' => 'en', 'titleTpl' => '%%occasion%% %%sep%% %%sitename%%', 'robotsDefault' => ['index' => false, 'follow' => true],
        ]]])->assertOk();

        $items = $this->index();
        $this->assertSame(['es' => false, 'en' => false], self::entry($items, 'zone', 'sayulita')['sitemap']);
        $this->assertSame(['es' => true, 'en' => true], self::entry($items, 'zone', 'bucerias')['sitemap']);
        $this->assertSame(['es' => true, 'en' => false], self::entry($items, 'occasion', 'christmas')['sitemap']);
        $this->assertSame(['es' => true, 'en' => true], self::entry($items, 'listing', 'allies')['sitemap']);

        // Misma regla que el SEO resuelto de cada entidad.
        foreach ([['zone', 'sayulita', 'es', false], ['zone', 'sayulita', 'en', false], ['occasion', 'christmas', 'en', false], ['occasion', 'christmas', 'es', true]] as [$type, $slug, $locale, $expected]) {
            $this->getJson(self::API."/seo/resolve?entityType={$type}&slug={$slug}&locale={$locale}")->assertOk()->assertJsonPath('data.sitemapInclude', $expected);
        }
    }
}
