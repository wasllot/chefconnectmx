<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Application\Actor;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\Integration\Cms\CmsTestCase;

/** Base de las pruebas HTTP del CMS: el arnés de integración del CMS y la sesión con `Sanctum::actingAs`. */
abstract class CmsApiTestCase extends CmsTestCase
{
    protected const API = '/api/v1';

    /** Sesión de una persona (null = sin sesión). Antes se olvida la anterior: el guardia la recordaría entre peticiones. */
    protected function as(?Actor $actor): static
    {
        $this->app['auth']->forgetGuards();
        if ($actor !== null) {
            $user = User::query()->find($actor->userId);
            $this->assertInstanceOf(User::class, $user);
            Sanctum::actingAs($user);
        }

        return $this;
    }

    /** @param  TestResponse<Response>  $response */
    protected function assertApiError(TestResponse $response, int $status, string $code, ?string $reason = null): void
    {
        $response->assertStatus($status)->assertJsonPath('error.code', $code);
        $this->assertIsString($response->json('error.message'));
        $this->assertIsArray($response->json('error.details'));
        if ($reason !== null) {
            $response->assertJsonPath('error.details.reason', $reason);
        }
    }

    /** Crea (por HTTP) y publica una página con contenido; devuelve su id. */
    protected function publishViaApi(string $path = '/nosotros', string $locale = 'es', string $title = 'Nosotros'): string
    {
        $this->as($this->editor);
        $id = (string) $this->postJson(self::API.'/admin/cms/pages', ['locale' => $locale, 'path' => $path, 'title' => $title])->assertCreated()->json('data.pageId');
        $this->putJson(self::API."/admin/cms/pages/{$id}/draft", ['content' => self::content(), 'baseVersionNo' => 1, 'autosave' => false])->assertOk();
        $this->postJson(self::API."/admin/cms/pages/{$id}/publish", [])->assertOk();

        return $id;
    }
}
