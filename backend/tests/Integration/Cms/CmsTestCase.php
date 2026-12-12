<?php

declare(strict_types=1);

namespace Tests\Integration\Cms;

use App\Application\Actor;
use App\Application\UseCases\Cms\CreatePage;
use App\Application\UseCases\Cms\CreatePageInput;
use App\Application\UseCases\Cms\PublishPage;
use App\Application\UseCases\Cms\PublishPageInput;
use App\Application\UseCases\Cms\SaveDraft;
use App\Application\UseCases\Cms\SaveDraftInput;
use App\Application\UserRole;
use App\Domain\Cms\PageTemplate;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use Database\Seeders\CmsDefaultsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\IntegrationTestCase;
use Tests\Support\Fakes\ExternalFakes;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Base de las pruebas del CMS: MySQL real con el escenario base, una editora (rol `editor`), los valores iniciales del CMS
 * (`CmsDefaultsSeeder`), dobles de lo externo (almacenamiento en memoria, traductor que antepone `[en] `) y el front simulado con
 * `Http::fake` (los avisos de revalidación se envían en el acto: la cola de pruebas es síncrona).
 */
abstract class CmsTestCase extends IntegrationTestCase
{
    protected const FRONTEND = 'https://chefconnectmx.test';

    protected const REVALIDATE_SECRET = 'secreto-de-revalidacion';

    protected const INTERNAL_KEY = 'clave-interna-de-prueba';

    protected World $world;

    protected ExternalFakes $fakes;

    protected Actor $editor;

    protected Actor $admin;

    protected Actor $diner;

    /** Estado HTTP con el que responde el front simulado a `POST /api/revalidate`. */
    protected int $frontStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'chefconnect.frontend_url' => self::FRONTEND,
            'chefconnect.cms.revalidate_secret' => self::REVALIDATE_SECRET,
            'chefconnect.cms.preview_secret' => 'secreto-de-vista-previa',
            'chefconnect.cms.internal_api_key' => self::INTERNAL_KEY,
            'chefconnect.cms.max_upload_mb' => 10,
        ]);
        Http::fake(fn () => Http::response(['revalidated' => $this->frontStatus === 200], $this->frontStatus));
        $this->fakes = ExternalFakes::bind($this->app);
        $this->world = $this->seedWorld();
        $this->seed(CmsDefaultsSeeder::class);

        $this->editor = $this->createUser('00000000-0000-4000-a000-000000000001', UserRole::Editor, 'Elena Editora');
        $this->admin = $this->world->actors['admin'];
        $this->diner = $this->world->actors['diner'];
    }

    protected function createUser(string $id, UserRole $role, string $name): Actor
    {
        $now = Time::now()->format('Y-m-d H:i:s.v');
        DB::table('users')->insert([
            'id' => $id,
            'role' => $role->value,
            'full_name' => $name,
            'email' => str_replace(' ', '.', mb_strtolower($name)).'@example.test',
            'phone' => '+52 322 000 0000',
            'locale' => 'es',
            'password' => '!',
            'email_verified_at' => $now,
            'terms_version' => 'terms-test',
            'terms_accepted_at' => $now,
            'privacy_version' => 'privacy-test',
            'privacy_accepted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return new Actor($id, $role);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    protected function service(string $class): object
    {
        return $this->app->make($class);
    }

    /**
     * Sobre de contenido válido: héroe, texto enriquecido y lo que se agregue.
     *
     * @param  list<array<string, mixed>>  $extra
     * @return array<string, mixed>
     */
    protected static function content(string $heading = 'Chefs privados en tu villa', array $extra = []): array
    {
        return [
            'schema' => 1,
            'puck' => [
                'root' => ['props' => ['title' => 'Nosotros']],
                'content' => [
                    ['type' => 'Hero', 'props' => ['id' => 'Hero-1', 'heading' => $heading, 'ctaHref' => '/allies']],
                    ['type' => 'RichText', 'props' => ['id' => 'RichText-1', 'body' => '<p>Somos una comunidad de chefs, mixólogos y sommeliers verificados que cocinan en tu villa de Bahía de Banderas.</p>']],
                    ...$extra,
                ],
                'zones' => [],
            ],
            'editor' => ['puck' => '0.24.2'],
        ];
    }

    protected function createPage(string $path = '/nosotros', Locale $locale = Locale::Es, string $title = 'Nosotros', ?string $translationGroupId = null, ?Actor $actor = null): string
    {
        return $this->service(CreatePage::class)->execute(new CreatePageInput(
            actor: $actor ?? $this->editor,
            locale: $locale,
            path: $path,
            title: $title,
            template: PageTemplate::Default,
            translationGroupId: $translationGroupId,
        ))->unwrap();
    }

    /**
     * @param  array<string, mixed>  $content
     * @return Result<array{versionNo: int, contentSha1: string, created: bool}>
     */
    protected function saveDraft(string $pageId, array $content, int $baseVersionNo, bool $autosave = false, ?Actor $actor = null): Result
    {
        return $this->service(SaveDraft::class)->execute(new SaveDraftInput($actor ?? $this->editor, $pageId, $content, $baseVersionNo, $autosave));
    }

    /** Crea, guarda contenido (versión 2) y publica. */
    protected function publishedPage(string $path = '/nosotros', Locale $locale = Locale::Es, string $title = 'Nosotros', ?string $translationGroupId = null): string
    {
        $id = $this->createPage($path, $locale, $title, $translationGroupId);
        $this->saveDraft($id, self::content(), 1)->unwrap();
        $this->service(PublishPage::class)->execute(new PublishPageInput($this->editor, $id))->unwrap();

        return $id;
    }
}
