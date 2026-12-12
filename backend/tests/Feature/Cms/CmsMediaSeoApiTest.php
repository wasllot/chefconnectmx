<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Cms\MediaLibraryTest;

/** API de medios, SEO, redirecciones y del registro de 404 (servicio con `X-Internal-Key`). */
final class CmsMediaSeoApiTest extends CmsApiTestCase
{
    #[Test]
    public function subir_medios_por_multipart_y_bloquear_el_borrado_en_uso(): void
    {
        $this->as($this->editor);
        $upload = $this->post(self::API.'/admin/media', [
            'files' => [UploadedFile::fake()->createWithContent('vista.png', MediaLibraryTest::png(1200, 800))],
        ], ['Accept' => 'application/json'])->assertCreated();
        $asset = $upload->json('data.items.0');
        $this->assertSame(['image/png', 'image', 1200, 800, 0], [$asset['mime'], $asset['kind'], $asset['width'], $asset['height'], $asset['usageCount']]);
        $this->assertSame([640, 1024, 1200], array_column($asset['variants'], 'width'));
        $this->assertSame(['es' => '', 'en' => ''], $asset['alt']);

        $this->patchJson(self::API."/admin/media/{$asset['id']}", ['alt' => ['es' => 'Vista', 'en' => 'View'], 'focalX' => 40])
            ->assertOk()->assertJsonPath('data.alt.en', 'View')->assertJsonPath('data.focalX', 40);
        $page = (string) $this->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/galeria', 'title' => 'Galería'])->json('data.pageId');
        $this->putJson(self::API."/admin/cms/pages/{$page}/draft", [
            'content' => self::content(extra: [['type' => 'ImageBand', 'props' => ['id' => 'IB-1', 'image' => ['mediaId' => $asset['id']]]]]),
            'baseVersionNo' => 1,
            'autosave' => false,
        ])->assertOk();

        $this->assertApiError($this->deleteJson(self::API."/admin/media/{$asset['id']}"), 409, 'invalid_transition', 'media_in_use');
        $this->getJson(self::API."/admin/media/{$asset['id']}/usage")->assertOk()->assertExactJson(['data' => [['entityType' => 'page', 'entityId' => $page, 'label' => 'Galería (/es/galeria)']]]);
        $this->getJson(self::API.'/admin/media?type=image&q=vista')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.usageCount', 1);

        // Publicada, la página resuelta trae el medio por su id, con ruta, alt y derivados.
        $this->postJson(self::API."/admin/cms/pages/{$page}/publish")->assertOk();
        $this->as(null)->getJson(self::API.'/cms/pages/resolve?locale=es&path=/galeria')->assertOk()
            ->assertJsonPath("data.page.media.{$asset['id']}.alt.es", 'Vista')
            ->assertJsonPath("data.page.media.{$asset['id']}.path", $asset['path'])
            ->assertJsonPath('data.page.seo.openGraph.image.mediaId', $asset['id'])
            ->assertJsonPath('data.page.seo.openGraph.image.width', 1200);
    }

    #[Test]
    public function las_subidas_invalidas_son_upload_invalid(): void
    {
        $this->as($this->editor);
        $svg = $this->post(self::API.'/admin/media', ['files' => [UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')]], ['Accept' => 'application/json']);

        $this->assertApiError($svg, 422, 'upload_invalid');
        $this->assertApiError($this->post(self::API.'/admin/media', [], ['Accept' => 'application/json']), 422, 'upload_invalid');
        $this->post(self::API.'/admin/media/folders', ['name' => 'Portadas'], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.name', 'Portadas');
        $this->getJson(self::API.'/admin/media/folders')->assertOk()->assertJsonPath('data.0.assetCount', 0);
    }

    #[Test]
    public function seo_resuelto_de_entidades_y_metadatos_por_entidad(): void
    {
        $zoneId = (string) DB::table('zones')->where('slug', 'sayulita')->value('id');

        $resolved = $this->as(null)->getJson(self::API.'/seo/resolve?entityType=zone&slug=sayulita&locale=en')->assertOk();
        $this->assertSame(['title', 'description', 'canonical', 'robots', 'openGraph', 'twitter', 'alternates', 'schema', 'breadcrumbTitle', 'focusKeyphrase', 'cornerstone', 'sitemapInclude'], array_keys($resolved->json('data')));
        $resolved->assertJsonPath('data.title', 'Private chefs in Sayulita · ChefConnectMX')
            ->assertJsonPath('data.schema', ['type' => 'CollectionPage', 'overrides' => []])
            ->assertJsonPath('data.alternates.1.url', self::FRONTEND.'/en/zones/sayulita');
        $this->assertStringContainsString('"overrides":{}', (string) $resolved->getContent());
        $this->assertNotNull($resolved->headers->get('ETag'));
        $this->assertApiError($this->getJson(self::API.'/seo/resolve?entityType=ally&slug=nadie&locale=es'), 404, 'not_found');
        $this->assertApiError($this->getJson(self::API.'/seo/resolve?entityType=page&slug=x&locale=es'), 422, 'validation_failed');

        $this->as($this->editor)->getJson(self::API."/admin/seo/meta/zone/{$zoneId}?locale=es")->assertOk()->assertJsonPath('data.exists', false)->assertJsonPath('data.robotsIndex', true);
        $this->putJson(self::API."/admin/seo/meta/zone/{$zoneId}?locale=es", ['seoTitle' => 'Chef en %%zone%%', 'focusKeyphrase' => 'chef sayulita', 'robotsAdvanced' => ['maxImagePreview' => 'large']])
            ->assertOk()->assertJsonPath('data.exists', true)->assertJsonPath('data.seoTitle', 'Chef en %%zone%%');
        $this->assertApiError($this->putJson(self::API."/admin/seo/meta/zone/{$zoneId}?locale=es", ['canonicalUrl' => 'https://otro.com/x']), 422, 'validation_failed', 'invalid_canonical');
        $this->assertApiError($this->getJson(self::API.'/admin/seo/meta/ally/00000000-0000-4000-8000-999999999999?locale=es'), 404, 'not_found');
        $this->getJson(self::API.'/admin/seo/keyphrase/check?keyphrase=Chef%20Sayulita&locale=es')->assertOk()
            ->assertExactJson(['data' => ['usedBy' => [['entityType' => 'zone', 'entityId' => $zoneId, 'label' => 'Sayulita']]]]);
        $this->as(null)->getJson(self::API.'/seo/resolve?entityType=zone&slug=sayulita&locale=es')->assertJsonPath('data.title', 'Chef en Sayulita')
            ->assertJsonPath('data.robots.content', 'index, follow, max-image-preview:large');

        $this->as($this->editor)->getJson(self::API.'/admin/seo/audit')->assertOk()->assertJsonPath('data.totals.publishedPages', 0);
        $this->getJson(self::API.'/admin/seo/links/suggest?q=sayu&locale=es')->assertOk()->assertJsonPath('data.0', ['title' => 'Sayulita', 'path' => '/es/zones/sayulita', 'type' => 'zone']);
    }

    #[Test]
    public function ajustes_y_plantillas_seo_del_administrador(): void
    {
        $this->as($this->admin)->putJson(self::API.'/admin/seo/settings', ['separator' => '|', 'organization' => ['sameAs' => ['https://instagram.com/chefconnectmx']], 'robotsTxt' => 'Disallow: /privado'])
            ->assertOk()->assertJsonPath('data.separator', '|')->assertJsonPath('data.organization.name', 'ChefConnectMX');
        $this->assertApiError($this->putJson(self::API.'/admin/seo/settings', ['siteName' => '']), 422, 'validation_failed');
        // El panel envía el formulario completo: los textos vacíos de la organización y las verificaciones se guardan vacíos.
        $this->putJson(self::API.'/admin/seo/settings', [
            'organization' => ['name' => 'ChefConnectMX', 'legalName' => '', 'url' => '', 'logoMediaId' => null, 'sameAs' => ['https://instagram.com/chefconnectmx'], 'email' => '', 'phone' => ''],
            'verification' => ['google' => 'codigo-google', 'bing' => ''],
        ])->assertOk()->assertJsonPath('data.organization.legalName', '')->assertJsonPath('data.verification.google', 'codigo-google')
            ->assertJsonPath('data.verification.bing', '');
        $this->putJson(self::API.'/admin/seo/templates', ['templates' => [['entityType' => 'zone', 'locale' => 'es', 'titleTpl' => 'Cocina privada en %%zone%%', 'descriptionTpl' => '']]])
            ->assertOk()->assertJsonCount(10, 'data');

        $this->as(null)->getJson(self::API.'/seo/settings')->assertOk()->assertJsonPath('data.robotsTxt', 'Disallow: /privado')->assertJsonPath('data.organization.logo', null);
        $this->getJson(self::API.'/seo/resolve?entityType=zone&slug=sayulita&locale=es')->assertJsonPath('data.title', 'Cocina privada en Sayulita');
    }

    #[Test]
    public function redirecciones_crud_bucles_csv_probador_e_instantanea(): void
    {
        $this->as($this->editor);
        $id = (string) $this->postJson(self::API.'/admin/redirects', ['source' => '/our-chefs/', 'target' => '/es/allies?type=chef'])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/admin/redirects', ['source' => '/es/a', 'target' => '/es/b'])->assertCreated();
        $this->assertApiError($this->postJson(self::API.'/admin/redirects', ['source' => '/es/b', 'target' => '/es/a']), 422, 'validation_failed', 'redirect_loop');
        $this->patchJson(self::API."/admin/redirects/{$id}", ['statusCode' => 308, 'isActive' => true])->assertOk()->assertExactJson(['data' => null]);
        $this->getJson(self::API.'/admin/redirects?q=chefs')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.source', '/our-chefs')->assertJsonPath('data.items.0.statusCode', 308);
        $this->postJson(self::API.'/admin/redirects/test', ['path' => '/a', 'locale' => 'es'])->assertOk()
            ->assertExactJson(['data' => ['chain' => [['from' => '/es/a', 'to' => '/es/b', 'status' => 301]], 'loop' => false]]);

        $import = $this->post(self::API.'/admin/redirects/import', [
            'file' => UploadedFile::fake()->createWithContent('wp.csv', "source,target,code\n/register/,/es/register,301\n/our-chefs,/es,301\n/bad,ftp://x,301\n"),
        ], ['Accept' => 'application/json'])->assertOk();
        $import->assertExactJson(['data' => ['created' => 1, 'skipped' => 1, 'errors' => [['line' => 4, 'message' => 'El destino debe ser una ruta del sitio (/…) o una URL http(s)']]]]);

        $csv = $this->get(self::API.'/admin/redirects/export', ['Accept' => 'application/json'])->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBFsource,target,code", (string) $csv->getContent());
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('redirecciones-2027-01-10.csv', (string) $csv->headers->get('Content-Disposition'));

        $snapshot = $this->as(null)->getJson(self::API.'/cms/redirects/snapshot')->assertOk();
        $snapshot->assertJsonPath('data.rules.0', ['m' => 'exact', 's' => '/our-chefs', 't' => '/es/allies?type=chef', 'c' => 308, 'q' => true]);
        $this->assertSame('"'.$snapshot->json('data.version').'"', $snapshot->headers->get('ETag'));
        $this->getJson(self::API.'/cms/redirects/snapshot', ['If-None-Match' => (string) $snapshot->headers->get('ETag')])->assertStatus(304);

        $this->as($this->editor)->deleteJson(self::API."/admin/redirects/{$id}")->assertOk();
        $this->assertApiError($this->deleteJson(self::API."/admin/redirects/{$id}"), 404, 'not_found');
    }

    #[Test]
    public function el_registro_de_404_exige_la_clave_de_servicio(): void
    {
        $this->assertApiError($this->as(null)->postJson(self::API.'/cms/not-found', ['path' => '/our-chefs']), 401, 'unauthenticated');
        $this->assertApiError($this->postJson(self::API.'/cms/not-found', ['path' => '/our-chefs'], ['X-Internal-Key' => 'otra']), 401, 'unauthenticated');

        $this->postJson(self::API.'/cms/not-found', ['path' => '/our-chefs', 'locale' => 'es', 'referrer' => 'https://google.com/'], ['X-Internal-Key' => self::INTERNAL_KEY])->assertNoContent();
        $this->postJson(self::API.'/cms/not-found', ['path' => '/wp-login.php'], ['X-Internal-Key' => self::INTERNAL_KEY])->assertNoContent();
        $this->assertSame(1, DB::table('not_found_log')->count());

        config(['chefconnect.cms.internal_api_key' => null]);
        $this->assertApiError($this->postJson(self::API.'/cms/not-found', ['path' => '/x'], ['X-Internal-Key' => '']), 401, 'unauthenticated');

        $this->as($this->editor);
        $list = $this->getJson(self::API.'/admin/seo/not-found?status=open')->assertOk();
        $list->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.path', '/our-chefs')->assertJsonPath('data.items.0.referrerHost', 'google.com');
        $id = (int) $list->json('data.items.0.id');
        $this->postJson(self::API."/admin/seo/not-found/{$id}/redirect", ['target' => '/es/allies?type=chef'])->assertCreated()->assertJsonStructure(['data' => ['redirectId']]);
        $this->patchJson(self::API."/admin/seo/not-found/{$id}", ['status' => 'ignored'])->assertOk();
        $this->getJson(self::API.'/admin/seo/not-found?status=ignored')->assertJsonPath('data.total', 1);
    }
}
