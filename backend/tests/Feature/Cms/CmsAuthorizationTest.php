<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use PHPUnit\Framework\Attributes\Test;

/** Quién entra a la administración del contenido: sin sesión 401, comensal/aliado 403, editor y administrador sí. */
final class CmsAuthorizationTest extends CmsApiTestCase
{
    private const ADMIN_READS = [
        '/admin/cms/pages',
        '/admin/cms/blocks',
        '/admin/cms/templates',
        '/admin/cms/globals/header?locale=es',
        '/admin/media',
        '/admin/media/folders',
        '/admin/redirects',
        '/admin/seo/not-found',
        '/admin/seo/audit',
    ];

    #[Test]
    public function sin_sesion_responde_401(): void
    {
        foreach (self::ADMIN_READS as $path) {
            $this->assertApiError($this->as(null)->getJson(self::API.$path), 401, 'unauthenticated');
        }
    }

    #[Test]
    public function comensal_y_aliado_reciben_403(): void
    {
        foreach ([$this->diner, $this->world->actors['ally']] as $actor) {
            foreach (self::ADMIN_READS as $path) {
                $this->assertApiError($this->as($actor)->getJson(self::API.$path), 403, 'forbidden');
            }
            $this->assertApiError($this->as($actor)->postJson(self::API.'/admin/cms/pages', ['locale' => 'es', 'path' => '/x', 'title' => 'X']), 403, 'forbidden');
        }
    }

    #[Test]
    public function editor_y_administrador_administran_el_contenido(): void
    {
        foreach ([$this->editor, $this->admin] as $actor) {
            foreach (self::ADMIN_READS as $path) {
                $this->as($actor)->getJson(self::API.$path)->assertOk();
            }
        }
        $this->as($this->editor)->getJson(self::API.'/admin/cms/pages')->assertExactJson(['data' => ['items' => [], 'total' => 0]]);
    }

    #[Test]
    public function plantillas_y_ajustes_seo_son_solo_del_administrador(): void
    {
        foreach (['/admin/seo/templates', '/admin/seo/settings'] as $path) {
            $this->assertApiError($this->as($this->editor)->getJson(self::API.$path), 403, 'forbidden');
            $this->as($this->admin)->getJson(self::API.$path)->assertOk();
        }
        $this->assertApiError($this->as($this->editor)->putJson(self::API.'/admin/seo/settings', ['separator' => '|']), 403, 'forbidden');

        $templates = $this->as($this->admin)->getJson(self::API.'/admin/seo/templates')->assertOk()->json('data');
        $this->assertCount(10, $templates);
        $this->assertSame(['entityType', 'locale', 'titleTpl', 'descriptionTpl', 'ogTitleTpl', 'ogDescriptionTpl', 'robotsDefault', 'schemaType', 'isDefault', 'updatedAt'], array_keys($templates[0]));
    }

    #[Test]
    public function las_rutas_publicas_no_piden_sesion(): void
    {
        $this->as(null)->getJson(self::API.'/cms/globals?locale=es')->assertOk()
            ->assertJsonPath('data.header.menu.0.label', 'Chefs')
            ->assertJsonPath('data.announcement.text', 'Experiencias culinarias únicas')
            ->assertJsonPath('data.footer.legal.1.href', '/legal/privacy');
        $this->getJson(self::API.'/cms/globals?locale=en')->assertOk()->assertJsonPath('data.header.menu.4.label', 'Become an ally');
        $this->getJson(self::API.'/cms/pages/index')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson(self::API.'/seo/settings')->assertOk()->assertJsonPath('data.siteName', 'ChefConnectMX')->assertJsonPath('data.separator', '·');
        $this->getJson(self::API.'/cms/redirects/snapshot')->assertOk()->assertJsonPath('data.rules', []);
        $this->assertApiError($this->getJson(self::API.'/cms/globals'), 422, 'validation_failed');
    }
}
