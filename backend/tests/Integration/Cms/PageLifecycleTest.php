<?php

declare(strict_types=1);

namespace Tests\Integration\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\UseCases\Cms\ArchivePage;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Cms\CreatePage;
use App\Application\UseCases\Cms\CreatePageInput;
use App\Application\UseCases\Cms\DuplicatePage;
use App\Application\UseCases\Cms\DuplicatePageInput;
use App\Application\UseCases\Cms\PublishPage;
use App\Application\UseCases\Cms\PublishPageInput;
use App\Application\UseCases\Cms\PublishScheduledPages;
use App\Application\UseCases\Cms\ResolvePage;
use App\Application\UseCases\Cms\ResolvePageInput;
use App\Application\UseCases\Cms\RestoreVersion;
use App\Application\UseCases\Cms\RestoreVersionInput;
use App\Application\UseCases\Cms\TranslatePage;
use App\Application\UseCases\Cms\TranslatePageInput;
use App\Application\UseCases\Cms\UnpublishPage;
use App\Application\UseCases\Cms\UpdatePage;
use App\Application\UseCases\Cms\UpdatePageInput;
use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageTemplate;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

/** Ciclo de vida de una página del builder: borrador → publicar → resolver, versiones, programación, rutas y traducciones. */
final class PageLifecycleTest extends CmsTestCase
{
    private function resolve(string $path, Locale $locale = Locale::Es): Result
    {
        return $this->service(ResolvePage::class)->execute(new ResolvePageInput($locale, $path));
    }

    #[Test]
    public function borrador_publicar_y_resolver(): void
    {
        $id = $this->createPage('/nosotros');
        $this->assertSame('not_found', $this->resolve('/nosotros')->error()->errorCode->value, 'Un borrador no se ve en público');

        $saved = $this->saveDraft($id, self::content(), 1)->unwrap();
        $this->assertSame(['versionNo' => 2, 'created' => true], ['versionNo' => $saved['versionNo'], 'created' => $saved['created']]);

        $outcome = $this->service(PublishPage::class)->execute(new PublishPageInput($this->editor, $id))->unwrap();
        $this->assertSame(PageStatus::Published, $outcome->status);
        $this->assertSame(2, $outcome->versionNo);

        $resolved = $this->resolve('/Nosotros/')->unwrap()->page;
        $this->assertNotNull($resolved);
        $this->assertSame($id, $resolved->page->id);
        $this->assertSame('Chefs privados en tu villa', $resolved->version->content->components()[0]['props']['heading']);
        $this->assertSame('Nosotros · ChefConnectMX', $resolved->seo->composed->title);
        $this->assertStringStartsWith('Somos una comunidad de chefs', $resolved->seo->composed->description);
        $this->assertSame(self::FRONTEND.'/es/nosotros', $resolved->seo->composed->canonical);
        $this->assertSame([['Inicio', '/'], ['Nosotros', '/nosotros']], array_map(static fn ($b): array => [$b->name, $b->path], $resolved->breadcrumbs));
        $this->assertSame(VersionKind::Published, $this->service(CmsQueries::class)->version($id, 2)?->kind);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'cms.page.published')->where('entity_id', $id)->count());
    }

    #[Test]
    public function publicar_avisa_al_front_con_una_firma_hmac(): void
    {
        $this->publishedPage('/nosotros');

        Http::assertSent(static function (Request $request): bool {
            $tags = $request['tags'];

            return $request->url() === self::FRONTEND.'/api/revalidate'
                && hash_equals(hash_hmac('sha256', $request->body(), self::REVALIDATE_SECRET), $request->header('X-Signature')[0])
                && $request->header('X-Timestamp')[0] === (string) $request['timestamp']
                && is_array($tags) && in_array('cms:path:es:/nosotros', $tags, true) && in_array('cms:sitemap', $tags, true)
                && $request['paths'] === ['/es/nosotros'];
        });
    }

    #[Test]
    public function un_aviso_de_revalidacion_caido_no_revierte_la_publicacion(): void
    {
        $this->frontStatus = 500;

        $id = $this->publishedPage('/nosotros');

        $this->assertTrue($this->resolve('/nosotros')->isOk());
        $this->assertSame('published', DB::table('pages')->where('id', $id)->value('status'));
        $this->assertTrue($this->logger->has('error', 'No se pudo enviar el aviso "revalidación del front"'));
    }

    #[Test]
    public function otra_persona_guardo_antes_conflicto_de_version(): void
    {
        $id = $this->createPage();
        $this->saveDraft($id, self::content('Versión de Elena'), 1)->unwrap();

        $conflict = $this->saveDraft($id, self::content('Versión vieja'), 1, actor: $this->admin);

        $this->assertSame('concurrency_conflict', $conflict->error()->errorCode->value);
        $this->assertSame(2, $conflict->error()->details['currentVersionNo']);
        $this->assertSame('Versión de Elena', $this->service(CmsQueries::class)->latestVersion($id)?->content->components()[0]['props']['heading']);
    }

    #[Test]
    public function un_contenido_identico_no_crea_otra_version_y_el_guardado_manual_promueve_el_autoguardado(): void
    {
        $id = $this->createPage();
        $this->saveDraft($id, self::content(), 1, autosave: true)->unwrap();

        $again = $this->saveDraft($id, self::content(), 2, autosave: false)->unwrap();

        $this->assertFalse($again['created']);
        $this->assertSame(2, $again['versionNo']);
        $this->assertSame(VersionKind::Draft, $this->service(CmsQueries::class)->version($id, 2)?->kind);
    }

    #[Test]
    public function se_conservan_solo_los_ultimos_50_autoguardados(): void
    {
        $id = $this->createPage();
        for ($n = 1; $n <= 53; $n++) {
            $this->saveDraft($id, self::content("Autoguardado {$n}"), $n, autosave: true)->unwrap();
        }

        $this->assertSame(50, DB::table('page_versions')->where('page_id', $id)->where('kind', 'autosave')->count());
        $this->assertSame(1, DB::table('page_versions')->where('page_id', $id)->where('version_no', 1)->count(), 'La versión inicial (borrador) se conserva');
        $this->assertSame(54, (int) DB::table('page_versions')->where('page_id', $id)->max('version_no'));
    }

    #[Test]
    public function restaurar_crea_una_version_nueva_sin_tocar_lo_publicado(): void
    {
        $id = $this->publishedPage();
        $this->saveDraft($id, self::content('Cambio sin publicar'), 2)->unwrap();

        $restored = $this->service(RestoreVersion::class)->execute(new RestoreVersionInput($this->editor, $id, 2))->unwrap();

        $this->assertSame(4, $restored);
        $queries = $this->service(CmsQueries::class);
        $this->assertSame('Chefs privados en tu villa', $queries->version($id, 4)?->content->components()[0]['props']['heading']);
        $this->assertSame('Restaurada desde la versión 2', $queries->version($id, 4)?->note);
        $this->assertSame('not_found', $this->service(RestoreVersion::class)->execute(new RestoreVersionInput($this->editor, $id, 99))->error()->errorCode->value);
    }

    #[Test]
    public function programar_y_despublicar_con_la_tarea_programada(): void
    {
        $id = $this->createPage();
        $this->saveDraft($id, self::content(), 1)->unwrap();
        $publishAt = $this->clock->now()->modify('+2 hours');
        $unpublishAt = $this->clock->now()->modify('+1 day');

        $outcome = $this->service(PublishPage::class)->execute(new PublishPageInput($this->editor, $id, null, $publishAt, $unpublishAt))->unwrap();
        $this->assertSame(PageStatus::Scheduled, $outcome->status);
        $this->assertTrue($this->resolve('/nosotros')->isErr());
        $this->assertSame(['published' => 0, 'unpublished' => 0], $this->service(PublishScheduledPages::class)->execute());

        $this->clock->advanceHours(2);
        $this->assertSame(['published' => 1, 'unpublished' => 0], $this->service(PublishScheduledPages::class)->execute());
        $this->assertTrue($this->resolve('/nosotros')->isOk());
        $this->assertSame(['published' => 0, 'unpublished' => 0], $this->service(PublishScheduledPages::class)->execute(), 'Es idempotente');

        $this->clock->advanceHours(22);
        $this->assertSame(['published' => 0, 'unpublished' => 1], $this->service(PublishScheduledPages::class)->execute());
        $this->assertTrue($this->resolve('/nosotros')->isErr());
        $this->artisan('cms:publish-scheduled')->assertSuccessful();
    }

    #[Test]
    public function una_version_programada_no_reemplaza_lo_publicado_hasta_su_hora(): void
    {
        $id = $this->publishedPage();
        $this->saveDraft($id, self::content('Nueva temporada'), 2)->unwrap();
        $this->service(PublishPage::class)->execute(new PublishPageInput($this->editor, $id, 3, $this->clock->now()->modify('+1 hour')))->unwrap();

        $this->assertSame('Chefs privados en tu villa', $this->resolve('/nosotros')->unwrap()->page?->version->content->components()[0]['props']['heading']);
        $this->clock->advanceHours(1);
        $this->service(PublishScheduledPages::class)->execute();
        $this->assertSame('Nueva temporada', $this->resolve('/nosotros')->unwrap()->page?->version->content->components()[0]['props']['heading']);
    }

    #[Test]
    public function rutas_reservadas_repetidas_y_paginas_de_sistema(): void
    {
        $reserved = $this->service(CreatePage::class)->execute(new CreatePageInput(
            $this->editor, Locale::Es, '/how-it-works/detalle', 'Cómo funciona', PageTemplate::Default,
        ));
        $this->assertSame('reserved_path', $reserved->error()->details['reason']);
        // La ruta exacta de una página en código editable sí se acepta (la del CMS la reemplaza; la de código es el respaldo).
        $this->assertTrue($this->service(CreatePage::class)->execute(new CreatePageInput(
            $this->editor, Locale::Es, '/how-it-works', 'Cómo funciona', PageTemplate::Default,
        ))->isOk());

        $this->createPage('/nosotros');
        $taken = $this->service(CreatePage::class)->execute(new CreatePageInput(
            $this->editor, Locale::Es, '/nosotros', 'Otra', PageTemplate::Default,
        ));
        $this->assertSame('path_taken', $taken->error()->details['reason']);
        // La misma ruta en el otro idioma sí se puede.
        $this->createPage('/nosotros', Locale::En, 'About us');

        $home = $this->createPage('/', Locale::Es, 'Inicio');
        $archive = $this->service(ArchivePage::class)->execute(new CmsActionInput($this->editor, $home));
        $this->assertSame('system_page', $archive->error()->details['reason']);
        $move = $this->service(UpdatePage::class)->execute(new UpdatePageInput($this->editor, $home, path: '/inicio'));
        $this->assertSame('system_page', $move->error()->details['reason']);
    }

    #[Test]
    public function archivar_saca_del_publico_y_libera_la_ruta(): void
    {
        $id = $this->publishedPage();

        $this->service(ArchivePage::class)->execute(new CmsActionInput($this->editor, $id))->unwrap();

        $this->assertTrue($this->resolve('/nosotros')->isErr());
        $this->assertNotSame($id, $this->createPage('/nosotros'));
        $this->assertNull(DB::table('pages')->where('id', $id)->value('live_path'));
    }

    #[Test]
    public function cambiar_la_ruta_de_una_pagina_publicada_crea_una_redireccion_301_sin_cadenas(): void
    {
        $id = $this->publishedPage('/quienes-somos');
        $first = $this->service(UpdatePage::class)->execute(new UpdatePageInput($this->editor, $id, path: '/nosotros'))->unwrap();
        $this->assertTrue($first['redirectCreated']);

        $this->service(UpdatePage::class)->execute(new UpdatePageInput($this->editor, $id, path: '/sobre-nosotros'))->unwrap();

        $old = $this->resolve('/quienes-somos')->unwrap();
        $this->assertNull($old->page);
        $this->assertSame('/es/sobre-nosotros', $old->redirectTo, 'La primera ruta apunta directo a la última');
        $this->assertSame(301, $old->redirectStatus);
        $this->assertSame(2, DB::table('redirects')->where('origin', 'auto_slug_change')->count());
        $this->assertSame(0, DB::table('redirects')->where('target', '/es/nosotros')->count());

        // Volver a una ruta anterior borra la redirección que salía de ella (la página vive ahí otra vez).
        $this->service(UpdatePage::class)->execute(new UpdatePageInput($this->editor, $id, path: '/quienes-somos'))->unwrap();
        $this->assertTrue($this->resolve('/quienes-somos')->unwrap()->page !== null);
        $this->assertSame(0, DB::table('redirects')->where('source_path', '/es/quienes-somos')->count());
    }

    #[Test]
    public function cambiar_la_ruta_de_un_borrador_no_crea_redireccion(): void
    {
        $id = $this->createPage('/borrador');

        $this->assertFalse($this->service(UpdatePage::class)->execute(new UpdatePageInput($this->editor, $id, path: '/otro'))->unwrap()['redirectCreated']);
        $this->assertSame(0, DB::table('redirects')->count());
    }

    #[Test]
    public function el_html_del_texto_enriquecido_se_sanea_al_guardar(): void
    {
        $id = $this->createPage();
        $this->saveDraft($id, self::content(extra: [['type' => 'RichText', 'props' => [
            'id' => 'RichText-2',
            'body' => '<p onclick="x()">Hola <script>alert(1)</script><a href="javascript:alert(1)">mal</a> <a href="https://chefconnectmx.com" target="_blank">bien</a></p><img src=x onerror=y>',
        ]]]), 1)->unwrap();

        $html = $this->service(CmsQueries::class)->latestVersion($id)?->content->components()[2]['props']['body'];

        $this->assertIsString($html);
        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('href="https://chefconnectmx.com"', $html);
        $this->assertStringContainsString('noopener', $html);
    }

    #[Test]
    public function traducir_crea_la_pagina_hermana_y_el_hreflang_aparece_al_publicar_ambas(): void
    {
        $es = $this->publishedPage('/nosotros');

        $en = $this->service(TranslatePage::class)->execute(new TranslatePageInput($this->editor, $es, Locale::En))->unwrap();

        $queries = $this->service(CmsQueries::class);
        $page = $queries->findPage($en);
        $this->assertSame(Locale::En, $page?->locale);
        $this->assertSame('/nosotros', $page?->path->value);
        $this->assertSame('[en] Nosotros', $page?->title);
        $version = $queries->latestVersion($en);
        $this->assertSame('[en] Chefs privados en tu villa', $version?->content->components()[0]['props']['heading']);
        $this->assertSame('/allies', $version?->content->components()[0]['props']['ctaHref'], 'Las URL no se traducen');
        $this->assertStringContainsString('requiere revisión', (string) $version?->note);
        $this->assertSame('translation_exists', $this->service(TranslatePage::class)->execute(new TranslatePageInput($this->editor, $es, Locale::En))->error()->details['reason']);

        $this->assertSame(['es'], array_map(static fn ($a): string => $a->locale->value, $this->resolve('/nosotros')->unwrap()->page?->seo->alternates ?? []));
        $this->service(PublishPage::class)->execute(new PublishPageInput($this->editor, $en))->unwrap();
        $alternates = $this->resolve('/nosotros')->unwrap()->page?->seo->alternates ?? [];
        $this->assertSame([['es', self::FRONTEND.'/es/nosotros'], ['en', self::FRONTEND.'/en/nosotros']], array_map(static fn ($a): array => [$a->locale->value, $a->url], $alternates));
    }

    #[Test]
    public function una_traduccion_fallida_deja_la_copia_en_el_idioma_original(): void
    {
        $this->fakes->translator->fail = true;
        $es = $this->publishedPage('/nosotros');

        $en = $this->service(TranslatePage::class)->execute(new TranslatePageInput($this->editor, $es, Locale::En))->unwrap();

        $version = $this->service(CmsQueries::class)->latestVersion($en);
        $this->assertSame('Chefs privados en tu villa', $version?->content->components()[0]['props']['heading']);
        $this->assertStringContainsString('sin traducir', (string) $version?->note);
    }

    #[Test]
    public function duplicar_copia_el_contenido_en_otra_ruta(): void
    {
        $source = $this->publishedPage('/nosotros');

        $copy = $this->service(DuplicatePage::class)->execute(new DuplicatePageInput($this->editor, $source, '/nosotros-copia'))->unwrap();

        $page = $this->service(CmsQueries::class)->findPage($copy);
        $this->assertSame('Nosotros (copia)', $page?->title);
        $this->assertSame(PageStatus::Draft, $page?->status);
        $this->assertSame(
            $this->service(CmsQueries::class)->latestVersion($source)?->contentSha1,
            $this->service(CmsQueries::class)->latestVersion($copy)?->contentSha1,
        );
    }

    #[Test]
    public function despublicar_devuelve_la_pagina_a_borrador(): void
    {
        $id = $this->publishedPage();

        $this->service(UnpublishPage::class)->execute(new CmsActionInput($this->editor, $id))->unwrap();

        $this->assertTrue($this->resolve('/nosotros')->isErr());
        $this->assertSame('draft', DB::table('pages')->where('id', $id)->value('status'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'cms.page.unpublished')->count());
    }

    #[Test]
    public function solo_editores_y_administradores_administran_el_contenido(): void
    {
        $forbidden = $this->service(CreatePage::class)->execute(new CreatePageInput(
            $this->diner, Locale::Es, '/x', 'X', PageTemplate::Default,
        ));
        $this->assertSame('forbidden', $forbidden->error()->errorCode->value);

        $byAdmin = $this->createPage('/por-admin', actor: $this->admin);
        $this->assertSame('forbidden', $this->saveDraft($byAdmin, self::content(), 1, actor: $this->world->actors['ally'])->error()->errorCode->value);
    }

    #[Test]
    public function el_contenido_invalido_no_se_guarda(): void
    {
        $id = $this->createPage();
        $content = self::content(extra: [['type' => 'Script', 'props' => ['id' => 'S-1']]]);

        $result = $this->saveDraft($id, $content, 1);

        $this->assertSame('validation_failed', $result->error()->errorCode->value);
        $this->assertSame('type_not_allowed', $result->error()->details['issues'][0]['rule']);
        $this->assertSame(1, DB::table('page_versions')->where('page_id', $id)->count());
    }
}
