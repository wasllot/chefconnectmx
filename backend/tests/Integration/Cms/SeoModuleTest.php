<?php

declare(strict_types=1);

namespace Tests\Integration\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\SitemapEntry;
use App\Application\UseCases\Cms\PublishPage;
use App\Application\UseCases\Cms\PublishPageInput;
use App\Application\UseCases\Cms\ResolvePage;
use App\Application\UseCases\Cms\ResolvePageInput;
use App\Application\UseCases\Seo\CheckKeyphrase;
use App\Application\UseCases\Seo\CheckKeyphraseInput;
use App\Application\UseCases\Seo\CreateRedirect;
use App\Application\UseCases\Seo\GetSeoSettings;
use App\Application\UseCases\Seo\LinkSuggestion;
use App\Application\UseCases\Seo\RedirectDraft;
use App\Application\UseCases\Seo\ResolvedSeo;
use App\Application\UseCases\Seo\ResolveEntitySeo;
use App\Application\UseCases\Seo\ResolveEntitySeoInput;
use App\Application\UseCases\Seo\RunSeoAudit;
use App\Application\UseCases\Seo\SaveRedirectInput;
use App\Application\UseCases\Seo\SaveSeoMeta;
use App\Application\UseCases\Seo\SaveSeoMetaInput;
use App\Application\UseCases\Seo\SaveSeoSettings;
use App\Application\UseCases\Seo\SaveSeoSettingsInput;
use App\Application\UseCases\Seo\SaveSeoTemplates;
use App\Application\UseCases\Seo\SaveSeoTemplatesInput;
use App\Application\UseCases\Seo\SeoAuditItem;
use App\Application\UseCases\Seo\SuggestLinks;
use App\Application\UseCases\Seo\SuggestLinksInput;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/** Módulo SEO: resolución con plantillas y datos del catálogo, metadatos propios, frase clave, plantillas, ajustes y auditoría. */
final class SeoModuleTest extends CmsTestCase
{
    private function zoneId(): string
    {
        return (string) DB::table('zones')->where('slug', 'sayulita')->value('id');
    }

    /** @return Result<ResolvedSeo> */
    private function resolveEntity(SeoEntityType $type, string $slug, Locale $locale = Locale::Es): Result
    {
        return $this->service(ResolveEntitySeo::class)->execute(new ResolveEntitySeoInput($type, $slug, $locale));
    }

    /** @param  array<string, mixed>  $changes */
    private function saveMeta(SeoEntityType $type, string $id, array $changes, Locale $locale = Locale::Es): Result
    {
        return $this->service(SaveSeoMeta::class)->execute(new SaveSeoMetaInput($this->editor, $type, $id, $locale, $changes));
    }

    #[Test]
    public function resuelve_zonas_ocasiones_listado_y_aliados_con_las_plantillas_de_fabrica(): void
    {
        $zone = $this->resolveEntity(SeoEntityType::Zone, 'sayulita')->unwrap();
        $this->assertSame('Chefs privados en Sayulita · ChefConnectMX', $zone->composed->title);
        $this->assertSame(self::FRONTEND.'/es/zones/sayulita', $zone->composed->canonical);
        $this->assertSame([['es', '/zones/sayulita'], ['en', '/zones/sayulita']], array_map(static fn ($a): array => [$a->locale->value, $a->path], $zone->alternates));

        $occasion = $this->resolveEntity(SeoEntityType::Occasion, 'christmas', Locale::En)->unwrap();
        $this->assertSame('Christmas dinner with a private chef · ChefConnectMX', $occasion->composed->title);

        $listing = $this->resolveEntity(SeoEntityType::Listing, 'allies')->unwrap();
        $this->assertSame('Chefs, mixólogos y sommeliers privados · ChefConnectMX', $listing->composed->title);

        $ally = $this->resolveEntity(SeoEntityType::Ally, 'mariana-ortega')->unwrap();
        $this->assertSame('Mariana Ortega, chef privado en Sayulita · ChefConnectMX', $ally->composed->title);
        $this->assertSame('Chef privado en Sayulita: Cocina de autor. Reserva y paga en línea con ChefConnectMX.', $ally->composed->description);
        $this->assertSame('profile', $ally->ogType);
        $this->assertSame('Service', $ally->composed->schemaType);
        $this->assertSame(self::FRONTEND.'/es/chef/mariana-ortega', $ally->composed->canonical);

        $this->assertSame('not_found', $this->resolveEntity(SeoEntityType::Ally, 'nadie')->error()->errorCode->value);
        $this->assertSame('not_found', $this->resolveEntity(SeoEntityType::Occasion, 'halloween')->error()->errorCode->value);
        $this->assertSame('validation_failed', $this->resolveEntity(SeoEntityType::Page, 'nosotros')->error()->errorCode->value);
    }

    #[Test]
    public function los_metadatos_propios_cambian_el_seo_resuelto(): void
    {
        $meta = $this->saveMeta(SeoEntityType::Zone, $this->zoneId(), [
            'seoTitle' => 'Chef privado en %%zone%% %%sep%% %%sitename%%',
            'metaDescription' => 'La mejor cocina privada de %%zone%%.',
            'robotsIndex' => false,
            'robotsAdvanced' => ['noarchive' => true],
            'focusKeyphrase' => 'Chef privado Sayulita',
            'scoreSeo' => 72,
        ])->unwrap();

        $this->assertFalse($meta->sitemapInclude, 'noindex saca del sitemap');
        $this->assertNotNull($meta->analyzedAt);
        $seo = $this->resolveEntity(SeoEntityType::Zone, 'sayulita')->unwrap()->composed;
        $this->assertSame('Chef privado en Sayulita · ChefConnectMX', $seo->title);
        $this->assertSame('La mejor cocina privada de Sayulita.', $seo->description);
        $this->assertSame('noindex, follow, noarchive', $seo->robotsContent());
        $this->assertSame('chef privado sayulita', DB::table('seo_meta')->value('focus_keyphrase_norm'));

        // Solo cambian las claves enviadas.
        $again = $this->saveMeta(SeoEntityType::Zone, $this->zoneId(), ['robotsIndex' => true, 'sitemapInclude' => true])->unwrap();
        $this->assertSame('Chef privado en %%zone%% %%sep%% %%sitename%%', $again->seoTitle);
        $this->assertTrue($again->sitemapInclude);
    }

    #[Test]
    public function valida_canonical_imagen_entidad_y_permisos(): void
    {
        $zone = $this->zoneId();

        $this->assertSame('invalid_canonical', $this->saveMeta(SeoEntityType::Zone, $zone, ['canonicalUrl' => 'https://otro-sitio.com/x'])->error()->details['reason']);
        $this->assertTrue($this->saveMeta(SeoEntityType::Zone, $zone, ['canonicalUrl' => self::FRONTEND.'/es/zones/sayulita'])->isOk());
        $this->assertSame('unknown_media', $this->saveMeta(SeoEntityType::Zone, $zone, ['ogImageMediaId' => '00000000-0000-4000-8000-999999999999'])->error()->details['reason']);
        $this->assertSame('invalid_schema_type', $this->saveMeta(SeoEntityType::Zone, $zone, ['schemaType' => 'Product'])->error()->details['reason']);
        $this->assertSame('not_found', $this->saveMeta(SeoEntityType::Zone, '00000000-0000-4000-8000-999999999999', [])->error()->errorCode->value);
        $forbidden = $this->service(SaveSeoMeta::class)->execute(new SaveSeoMetaInput($this->diner, SeoEntityType::Zone, $zone, Locale::Es, []));
        $this->assertSame('forbidden', $forbidden->error()->errorCode->value);
    }

    #[Test]
    public function avisa_si_la_frase_clave_ya_se_usa_en_otra_pagina_del_mismo_idioma(): void
    {
        $first = $this->createPage('/chef-sayulita', title: 'Chef en Sayulita');
        $second = $this->createPage('/cenas-sayulita', title: 'Cenas en Sayulita');
        $this->saveMeta(SeoEntityType::Page, $first, ['focusKeyphrase' => 'Chef privado Sayulita'])->unwrap();
        $check = $this->service(CheckKeyphrase::class);

        $used = $check->execute(new CheckKeyphraseInput('chef privado sayulitá', Locale::Es, SeoEntityType::Page, $second));
        $this->assertSame([['page', $first, 'Chef en Sayulita']], array_map(static fn ($r): array => [$r->entityType->value, $r->entityId, $r->label], $used));
        $this->assertSame([], $check->execute(new CheckKeyphraseInput('chef privado sayulita', Locale::Es, SeoEntityType::Page, $first)));
        $this->assertSame([], $check->execute(new CheckKeyphraseInput('chef privado sayulita', Locale::En)));
    }

    #[Test]
    public function las_plantillas_y_los_ajustes_los_cambia_solo_el_administrador(): void
    {
        $id = $this->publishedPage('/nosotros');
        $templates = [['entityType' => 'page', 'locale' => 'es', 'titleTpl' => '%%title%% %%sep%% %%sitename%% %%sep%% %%currentyear%%', 'descriptionTpl' => '%%excerpt%%']];

        $this->assertSame('forbidden', $this->service(SaveSeoTemplates::class)->execute(new SaveSeoTemplatesInput($this->editor, $templates))->error()->errorCode->value);
        $this->service(SaveSeoTemplates::class)->execute(new SaveSeoTemplatesInput($this->admin, $templates))->unwrap();
        $this->assertSame('forbidden', $this->service(SaveSeoSettings::class)->execute(new SaveSeoSettingsInput($this->editor, ['separator' => '|']))->error()->errorCode->value);
        $this->service(SaveSeoSettings::class)->execute(new SaveSeoSettingsInput($this->admin, ['separator' => '|', 'siteName' => 'ChefConnect MX']))->unwrap();

        $page = $this->service(ResolvePage::class)->execute(new ResolvePageInput(Locale::Es, '/nosotros'))->unwrap()->page;
        $this->assertSame($id, $page?->page->id);
        $this->assertSame('Nosotros | ChefConnect MX | 2027', $page?->seo->composed->title);
        $this->assertSame('ChefConnect MX', $this->service(GetSeoSettings::class)->execute()->settings->siteName);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'seo.templates.updated')->count());
    }

    #[Test]
    public function el_sitemap_solo_lleva_paginas_publicadas_e_indexables_con_sus_traducciones(): void
    {
        $es = $this->publishedPage('/nosotros');
        $group = (string) DB::table('pages')->where('id', $es)->value('translation_group_id');
        $this->publishedPage('/about-us', Locale::En, 'About us', $group);
        $hidden = $this->publishedPage('/privada', title: 'Privada');
        $this->saveMeta(SeoEntityType::Page, $hidden, ['robotsIndex' => false])->unwrap();
        $this->createPage('/borrador', title: 'Borrador');

        $entries = $this->service(CmsQueries::class)->sitemap(null);

        $this->assertSame(['en:/about-us', 'es:/nosotros'], array_map(static fn (SitemapEntry $e): string => "{$e->locale->value}:{$e->path}", $entries));
        $this->assertSame(['en', 'es'], array_map(static fn ($a): string => $a->locale->value, $entries[1]->alternates));
    }

    #[Test]
    public function la_auditoria_senala_huerfanas_duplicados_traducciones_y_cadenas(): void
    {
        $team = $this->publishedPage('/equipo', title: 'Nosotros');
        $about = $this->createPage('/nosotros', title: 'Nosotros');
        $this->saveDraft($about, self::content(extra: [['type' => 'Cta', 'props' => ['id' => 'Cta-1', 'label' => 'Conoce al equipo', 'href' => '/es/equipo']]]), 1)->unwrap();
        $this->service(PublishPage::class)->execute(new PublishPageInput($this->editor, $about))->unwrap();
        $this->saveMeta(SeoEntityType::Page, $about, ['seoTitle' => 'Quiénes somos', 'scoreSeo' => 30])->unwrap();
        $this->service(CreateRedirect::class)->execute(new SaveRedirectInput($this->editor, new RedirectDraft('/viejo', '/es/intermedio')))->unwrap();
        $this->service(CreateRedirect::class)->execute(new SaveRedirectInput($this->editor, new RedirectDraft('/es/intermedio', '/es/nosotros')))->unwrap();
        $this->publishedPage('/contacto', title: 'Contacto');
        $this->publishedPage('/contacto-2', title: 'Contacto');

        $report = $this->service(RunSeoAudit::class)->execute();
        $paths = static fn (array $items): array => array_map(static fn (SeoAuditItem $i): string => $i->path, $items);

        $this->assertSame(4, $report->publishedPages);
        $this->assertNotContains('/equipo', $paths($report->orphans), 'La página que recibe un enlace interno no es huérfana');
        $this->assertContains('/nosotros', $paths($report->orphans));
        $this->assertNotContains('/nosotros', $paths($report->missingTitle));
        $this->assertContains('/equipo', $paths($report->missingTitle));
        $this->assertCount(4, $report->missingTranslation);
        $this->assertSame(['/nosotros'], $paths($report->lowScores));
        $this->assertSame(['contacto · chefconnectmx'], array_column($report->duplicateTitles, 'value'));
        $this->assertSame('/viejo', $report->redirectChains[0]['from']);
        $this->assertCount(2, $report->redirectChains[0]['trace']->chain);
        $this->assertNotContains($team, array_map(static fn (SeoAuditItem $i): string => $i->entityId, $report->orphans));
    }

    #[Test]
    public function sugiere_enlaces_internos_a_paginas_zonas_y_ocasiones(): void
    {
        $this->publishedPage('/sayulita-guia', title: 'Guía de Sayulita');

        $suggestions = $this->service(SuggestLinks::class)->execute(new SuggestLinksInput('sayulita', Locale::Es));

        $this->assertSame(
            [['Guía de Sayulita', '/es/sayulita-guia', 'page'], ['Sayulita', '/es/zones/sayulita', 'zone']],
            array_map(static fn (LinkSuggestion $s): array => [$s->title, $s->path, $s->type], $suggestions),
        );
        $this->assertSame(['/en/occasions/christmas'], array_map(static fn (LinkSuggestion $s): string => $s->path, $this->service(SuggestLinks::class)->execute(new SuggestLinksInput('christmas', Locale::En))));
        $this->assertSame([], $this->service(SuggestLinks::class)->execute(new SuggestLinksInput('x', Locale::Es)));
    }
}
