<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/** API de páginas: alta, borrador con control de versión, validación del sobre, publicación, resolución con ETag y vista previa. */
final class CmsPagesApiTest extends CmsApiTestCase
{
    #[Test]
    public function crear_rechaza_rutas_reservadas_con_detalle_del_campo(): void
    {
        $response = $this->as($this->editor)->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/allies/nuevo', 'title' => 'X']);

        $this->assertApiError($response, 422, 'validation_failed', 'reserved_path');
        $response->assertJsonPath('error.details.fields.path.0', 'La ruta "/allies" está reservada por el sitio; elige otra');
        $this->assertApiError($this->postJson(self::API.'/admin/cms/pages', ['locale' => 'fr', 'path' => '/x', 'title' => 'X']), 422, 'validation_failed');
    }

    #[Test]
    public function una_pagina_en_codigo_editable_se_crea_en_su_ruta_exacta_y_se_resuelve(): void
    {
        $id = (string) $this->as($this->editor)->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/how-it-works', 'title' => 'Cómo funciona'])
            ->assertCreated()->json('data.pageId');
        $this->postJson(self::API."/admin/cms/pages/{$id}/publish", [])->assertOk();

        $this->getJson(self::API.'/cms/pages/resolve?locale=es&path=/how-it-works')
            ->assertOk()->assertJsonPath('data.page.path', '/how-it-works');
        $this->assertApiError(
            $this->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/how-it-works/detalle', 'title' => 'X']),
            422,
            'validation_failed',
            'reserved_path',
        );
    }

    #[Test]
    public function el_sobre_se_valida_en_la_api(): void
    {
        $id = (string) $this->as($this->editor)->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/nosotros', 'title' => 'Nosotros'])->assertCreated()->json('data.pageId');
        $content = self::content(extra: [['type' => 'Hero', 'props' => ['id' => 'H-2', 'ctaHref' => 'javascript:alert(1)']], ['type' => 'Iframe', 'props' => ['id' => 'I-1']]]);

        $response = $this->putJson(self::API."/admin/cms/pages/{$id}/draft", ['content' => $content, 'baseVersionNo' => 1, 'autosave' => true]);

        $this->assertApiError($response, 422, 'validation_failed', 'invalid_content');
        $this->assertSame(['unsafe_url', 'type_not_allowed'], array_column($response->json('error.details.issues'), 'rule'));
        $this->assertSame('puck.content[2].props.ctaHref', $response->json('error.details.issues.0.path'));
        $this->assertApiError($this->putJson(self::API."/admin/cms/pages/{$id}/draft", ['content' => 'texto', 'baseVersionNo' => 1, 'autosave' => true]), 422, 'validation_failed');
    }

    #[Test]
    public function borrador_con_control_de_version_y_textos_intactos(): void
    {
        $id = (string) $this->as($this->editor)->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/nosotros', 'title' => 'Nosotros'])->json('data.pageId');
        $content = self::content('  Con espacios  ', [['type' => 'Hero', 'props' => ['id' => 'H-2', 'heading' => '', 'ctaHref' => '']]]);

        $this->putJson(self::API."/admin/cms/pages/{$id}/draft", ['content' => $content, 'baseVersionNo' => 1, 'autosave' => true])
            ->assertOk()->assertJsonPath('data.versionNo', 2)->assertJsonPath('data.created', true);
        $conflict = $this->as($this->admin)->putJson(self::API."/admin/cms/pages/{$id}/draft", ['content' => self::content(), 'baseVersionNo' => 1, 'autosave' => false]);

        $this->assertApiError($conflict, 409, 'concurrency_conflict');
        $conflict->assertJsonPath('error.details.currentVersionNo', 2);
        $draft = $this->getJson(self::API."/admin/cms/pages/{$id}")->assertOk()->json('data.draft.content.puck.content');
        $this->assertSame('  Con espacios  ', $draft[0]['props']['heading'], 'El contenido no se recorta');
        $this->assertSame('', $draft[2]['props']['heading'], 'Las cadenas vacías no se vuelven null');
    }

    #[Test]
    public function detalle_historial_y_restaurar(): void
    {
        $id = $this->publishViaApi();
        $this->putJson(self::API."/admin/cms/pages/{$id}/draft", ['content' => self::content('Otro'), 'baseVersionNo' => 2, 'autosave' => false])->assertOk();

        $detail = $this->getJson(self::API."/admin/cms/pages/{$id}")->assertOk();
        $detail->assertJsonPath('data.page.status', 'published')
            ->assertJsonPath('data.page.publicPath', '/es/nosotros')
            ->assertJsonPath('data.page.latestVersionNo', 3)
            ->assertJsonPath('data.page.hasUnpublishedChanges', true)
            ->assertJsonPath('data.draft.versionNo', 3)
            ->assertJsonPath('data.published.versionNo', 2)
            ->assertJsonPath('data.published.kind', 'published')
            ->assertJsonPath('data.scheduled', null)
            ->assertJsonPath('data.seo', null);
        $this->assertSame([3, 2, 1], array_column($this->getJson(self::API."/admin/cms/pages/{$id}/versions")->assertOk()->json('data'), 'versionNo'));
        $this->getJson(self::API."/admin/cms/pages/{$id}/versions/1")->assertOk()->assertJsonPath('data.content.puck.root.props.title', 'Nosotros');
        $this->postJson(self::API."/admin/cms/pages/{$id}/restore", ['versionNo' => 2])->assertOk()->assertExactJson(['data' => ['versionNo' => 4]]);
        $this->assertApiError($this->getJson(self::API.'/admin/cms/pages/00000000-0000-4000-8000-999999999999'), 404, 'not_found');

        $list = $this->getJson(self::API.'/admin/cms/pages?status=published&sort=title&perPage=5')->assertOk();
        $list->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $id)->assertJsonPath('data.items.0.seo', ['scoreSeo' => null, 'scoreReadability' => null]);
    }

    #[Test]
    public function resolver_responde_con_etag_cache_publica_y_304(): void
    {
        $id = $this->publishViaApi();

        $response = $this->as(null)->getJson(self::API.'/cms/pages/resolve?locale=es&path=/nosotros')->assertOk();
        $response->assertJsonPath('data.page.id', $id)
            ->assertJsonPath('data.page.content.puck.content.0.props.heading', 'Chefs privados en tu villa')
            ->assertJsonPath('data.page.seo.title', 'Nosotros · ChefConnectMX')
            ->assertJsonPath('data.page.seo.robots.content', 'index, follow')
            ->assertJsonPath('data.page.seo.openGraph.locale', 'es_MX')
            ->assertJsonPath('data.page.alternates', [['locale' => 'es', 'path' => '/nosotros']])
            ->assertJsonPath('data.page.breadcrumbs.0', ['name' => 'Inicio', 'path' => '/']);
        $this->assertStringContainsString('"media":{}', (string) $response->getContent());
        $etag = (string) $response->headers->get('ETag');
        $this->assertMatchesRegularExpression('/^"[0-9a-f]{40}"$/', $etag);
        $this->assertSame('max-age=60, public, stale-while-revalidate=600', $response->headers->get('Cache-Control'));

        $cached = $this->getJson(self::API.'/cms/pages/resolve?locale=es&path=/nosotros', ['If-None-Match' => $etag]);
        $cached->assertStatus(304);
        $this->assertSame('', $cached->getContent());

        $this->assertApiError($this->getJson(self::API.'/cms/pages/resolve?locale=es&path=/no-existe'), 404, 'not_found');
        $this->assertApiError($this->getJson(self::API.'/cms/pages/resolve?locale=es'), 422, 'validation_failed');
    }

    #[Test]
    public function resolver_devuelve_la_redireccion_cuando_la_pagina_cambio_de_ruta(): void
    {
        $id = $this->publishViaApi('/quienes-somos');
        $this->patchJson(self::API."/admin/cms/pages/{$id}", ['path' => '/nosotros'])->assertOk()->assertExactJson(['data' => ['redirectCreated' => true]]);

        $this->as(null)->getJson(self::API.'/cms/pages/resolve?locale=es&path=/quienes-somos')
            ->assertOk()->assertExactJson(['data' => ['redirect' => ['to' => '/es/nosotros', 'status' => 301]]]);
        $this->getJson(self::API.'/cms/pages/index?locale=es')->assertOk()
            ->assertJsonPath('data.0.path', '/nosotros')
            ->assertJsonPath('data.0.alternates', [['locale' => 'es', 'path' => '/nosotros']]);
    }

    #[Test]
    public function la_vista_previa_exige_un_token_firmado_y_vigente(): void
    {
        $id = (string) $this->as($this->editor)->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/borrador', 'title' => 'Borrador'])->json('data.pageId');
        $this->putJson(self::API."/admin/cms/pages/{$id}/draft", ['content' => self::content('Solo en borrador'), 'baseVersionNo' => 1, 'autosave' => true])->assertOk();

        $link = $this->postJson(self::API."/admin/cms/pages/{$id}/preview-token", ['ttlMinutes' => 10])->assertOk();
        $token = (string) $link->json('data.token');
        $this->assertSame(self::FRONTEND.'/api/draft?token='.rawurlencode($token), $link->json('data.url'));
        $link->assertJsonPath('data.path', '/es/borrador')->assertJsonPath('data.expiresAt', '2027-01-10T18:10:00.000Z');

        $preview = $this->as(null)->getJson(self::API.'/cms/pages/preview?token='.rawurlencode($token))->assertOk();
        $preview->assertJsonPath('data.page.content.puck.content.0.props.heading', 'Solo en borrador')->assertJsonPath('data.page.status', 'draft');
        $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));

        $this->assertApiError($this->getJson(self::API.'/cms/pages/preview?token='.rawurlencode($token.'x')), 403, 'forbidden');
        $this->clock->advanceHours(0.2);
        $this->assertApiError($this->getJson(self::API.'/cms/pages/preview?token='.rawurlencode($token)), 403, 'forbidden');
        $this->assertApiError($this->getJson(self::API.'/cms/pages/resolve?locale=es&path=/borrador'), 404, 'not_found');
    }

    #[Test]
    public function programar_despublicar_archivar_y_paginas_de_sistema(): void
    {
        $id = $this->publishViaApi();
        $this->postJson(self::API."/admin/cms/pages/{$id}/publish", ['publishAt' => '2027-01-11T18:00:00Z', 'unpublishAt' => '2027-01-10T19:00:00Z'])
            ->assertStatus(422)->assertJsonPath('error.details.reason', 'invalid_schedule');
        $this->postJson(self::API."/admin/cms/pages/{$id}/publish", ['unpublishAt' => '2027-01-12T00:00:00.000Z'])
            ->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.unpublishAt', '2027-01-12T00:00:00.000Z');
        $this->postJson(self::API."/admin/cms/pages/{$id}/unpublish")->assertOk()->assertExactJson(['data' => null]);
        $this->deleteJson(self::API."/admin/cms/pages/{$id}")->assertOk();
        $this->assertSame('archived', DB::table('pages')->where('id', $id)->value('status'));

        $home = (string) $this->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/', 'title' => 'Inicio', 'template' => 'home'])->json('data.pageId');
        $this->assertApiError($this->deleteJson(self::API."/admin/cms/pages/{$home}"), 409, 'invalid_transition', 'system_page');
    }

    #[Test]
    public function globales_borrador_y_publicacion(): void
    {
        $this->as($this->editor)->getJson(self::API.'/admin/cms/globals/announcement?locale=es')->assertOk()
            ->assertJsonPath('data.published.text', 'Experiencias culinarias únicas')->assertJsonPath('data.hasUnpublishedChanges', false);
        $this->putJson(self::API.'/admin/cms/globals/announcement', ['locale' => 'es', 'content' => ['enabled' => true, 'text' => 'Temporada de Navidad', 'href' => '/occasions/christmas']])
            ->assertOk()->assertJsonPath('data.hasUnpublishedChanges', true);
        $this->assertApiError($this->putJson(self::API.'/admin/cms/globals/announcement', ['locale' => 'es', 'content' => ['href' => 'javascript:x']]), 422, 'validation_failed', 'invalid_content');
        $this->assertApiError($this->getJson(self::API.'/admin/cms/globals/sidebar?locale=es'), 404, 'not_found');

        $this->getJson(self::API.'/cms/globals?locale=es')->assertJsonPath('data.announcement.text', 'Experiencias culinarias únicas');
        $this->postJson(self::API.'/admin/cms/globals/announcement/publish', ['locale' => 'es'])->assertOk()->assertExactJson(['data' => null]);
        $this->getJson(self::API.'/cms/globals?locale=es')->assertJsonPath('data.announcement.text', 'Temporada de Navidad');
    }

    #[Test]
    public function bloques_y_plantillas_reutilizables(): void
    {
        $this->as($this->editor);
        $block = $this->postJson(self::API.'/admin/cms/blocks', ['name' => 'Garantías', 'kind' => 'section', 'content' => [['type' => 'Trust', 'props' => ['id' => 'T-1', 'title' => 'Pago protegido']]]])->assertCreated();
        $blockId = (string) $block->json('data.id');
        $this->putJson(self::API."/admin/cms/blocks/{$blockId}", ['name' => 'Garantías 2', 'content' => [['type' => 'Trust', 'props' => ['id' => 'T-1']]]])->assertOk()->assertJsonPath('data.name', 'Garantías 2');
        $this->assertApiError($this->postJson(self::API.'/admin/cms/blocks', ['name' => 'Mal', 'content' => [['type' => 'Script', 'props' => []]]]), 422, 'validation_failed');
        $this->getJson(self::API.'/admin/cms/blocks')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson(self::API."/admin/cms/blocks/{$blockId}")->assertOk();

        $template = $this->postJson(self::API.'/admin/cms/templates', ['name' => 'Landing de zona', 'description' => 'Héroe y texto', 'content' => self::content()])->assertCreated();
        $templateId = (string) $template->json('data.id');
        $page = (string) $this->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/desde-plantilla', 'title' => 'Desde plantilla', 'fromTemplateId' => $templateId])->json('data.pageId');
        $this->getJson(self::API."/admin/cms/pages/{$page}")->assertJsonPath('data.draft.content.puck.content.0.props.heading', 'Chefs privados en tu villa');
        $this->getJson(self::API.'/admin/cms/templates?locale=es')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson(self::API."/admin/cms/templates/{$templateId}")->assertOk();
    }
}
