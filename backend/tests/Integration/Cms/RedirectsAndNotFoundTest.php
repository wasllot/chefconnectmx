<?php

declare(strict_types=1);

namespace Tests\Integration\Cms;

use App\Application\Ports\Cms\RedirectListFilter;
use App\Application\Ports\Cms\SeoQueries;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Seo\CreateRedirect;
use App\Application\UseCases\Seo\DeleteRedirect;
use App\Application\UseCases\Seo\GetRedirectSnapshot;
use App\Application\UseCases\Seo\ImportRedirects;
use App\Application\UseCases\Seo\ImportRedirectsInput;
use App\Application\UseCases\Seo\RecordNotFound;
use App\Application\UseCases\Seo\RecordNotFoundInput;
use App\Application\UseCases\Seo\RedirectDraft;
use App\Application\UseCases\Seo\RedirectNotFound;
use App\Application\UseCases\Seo\RedirectNotFoundInput;
use App\Application\UseCases\Seo\RedirectsCsv;
use App\Application\UseCases\Seo\SaveRedirectInput;
use App\Application\UseCases\Seo\TestRedirect;
use App\Application\UseCases\Seo\TestRedirectInput;
use App\Application\UseCases\Seo\UpdateNotFound;
use App\Application\UseCases\Seo\UpdateNotFoundInput;
use App\Application\UseCases\Seo\UpdateRedirect;
use App\Application\UseCases\Seo\UpdateRedirectInput;
use App\Domain\Seo\NotFound\NotFoundStatus;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectOrigin;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

/** Redirecciones (CRUD, bucles, CSV, probador, instantánea) y monitor de 404. */
final class RedirectsAndNotFoundTest extends CmsTestCase
{
    /** @return Result<RedirectRule> */
    private function create(string $source, string $target, int $status = 301, RedirectMatchType $type = RedirectMatchType::Exact): Result
    {
        return $this->service(CreateRedirect::class)->execute(new SaveRedirectInput($this->editor, new RedirectDraft($source, $target, $status, $type)));
    }

    #[Test]
    public function crea_redirecciones_normalizadas_y_rechaza_origenes_repetidos(): void
    {
        $rule = $this->create('/Our-Chefs/', '/es/allies?type=chef')->unwrap();

        $this->assertSame('/our-chefs', $rule->sourcePath);
        $this->assertSame(RedirectOrigin::Manual, $rule->origin);
        $this->assertNull($rule->locale);
        $this->assertSame('es', $this->create('/es/viejo', '/es')->unwrap()->locale?->value);
        $this->assertSame('duplicate_source', $this->create('/our-chefs', '/es')->error()->details['reason']);
        $this->assertSame('', $this->create('/borrada', 'lo-que-sea', 410)->unwrap()->target);
        $this->assertSame('invalid_target', $this->create('/x', 'javascript:alert(1)')->error()->details['reason']);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'seo.redirect.created')->where('entity_id', $rule->id)->count());
        Http::assertSent(static fn (Request $r): bool => in_array('cms:redirects', (array) $r['tags'], true));
    }

    #[Test]
    public function rechaza_bucles_al_crear_y_al_editar(): void
    {
        $this->create('/a', '/b')->unwrap();
        $toC = $this->create('/b', '/c')->unwrap();

        $this->assertSame('redirect_loop', $this->create('/c', '/a')->error()->details['reason']);
        $this->assertSame('redirect_loop', $this->create('/docs', '/docs/v2', type: RedirectMatchType::Prefix)->error()->details['reason']);

        $update = $this->service(UpdateRedirect::class)->execute(new UpdateRedirectInput($this->editor, $toC->id, target: '/a'));
        $this->assertSame('redirect_loop', $update->error()->details['reason']);
        $ok = $this->service(UpdateRedirect::class)->execute(new UpdateRedirectInput($this->editor, $toC->id, target: '/d', statusCode: 302, note: 'Temporal'))->unwrap();
        $this->assertSame(['/d', 302, 'Temporal'], [$ok->target, $ok->statusCode, $ok->note]);

        $this->service(DeleteRedirect::class)->execute(new CmsActionInput($this->editor, $toC->id))->unwrap();
        $this->assertSame(1, $this->service(SeoQueries::class)->redirects(new RedirectListFilter)->total);
    }

    #[Test]
    public function el_probador_muestra_la_cadena_completa(): void
    {
        $this->create('/es/a', '/es/b')->unwrap();
        $this->create('/es/b', 'https://chefconnectmx.test/es/c')->unwrap();
        $this->create('^/es/c$', '/es/final', type: RedirectMatchType::Regex)->unwrap();

        $trace = $this->service(TestRedirect::class)->execute(new TestRedirectInput('/a', Locale::Es));

        $this->assertFalse($trace->loop);
        $this->assertSame(['/es/a', '/es/b', '/es/c'], array_map(static fn ($h): string => $h->from, $trace->chain));
        $this->assertSame('/es/final', $trace->chain[2]->to);
    }

    #[Test]
    public function importa_csv_con_encabezado_punto_y_coma_bom_y_errores_por_linea(): void
    {
        $this->create('/blog', '/es')->unwrap();
        $csv = "\xEF\xBB\xBFsource;target;code;type\r\n"
            ."/our-chefs/;/es/allies?type=chef;301;exact\r\n"
            ."/blog;/es/blog;301;exact\r\n"
            ."/register/;javascript:alert(1);301;exact\r\n"
            ."/login/;/es/login;303;exact\r\n"
            ."^/category/(.+)$;/es/zones/\$1;301;regex\r\n"
            ."/gone;;410;exact\r\n";

        $report = $this->service(ImportRedirects::class)->execute(new ImportRedirectsInput($this->editor, $csv))->unwrap();

        $this->assertSame(3, $report->created);
        $this->assertSame(1, $report->skipped);
        $this->assertSame([4, 5], array_column($report->errors, 'line'));
        $this->assertSame(3, DB::table('redirects')->where('origin', 'import')->count());

        $exported = RedirectsCsv::build($this->service(SeoQueries::class)->allRedirects());
        $this->assertStringStartsWith("source,target,code,type,preserve_query,active,origin,hits,note\r\n", $exported);
        $this->assertStringContainsString('/our-chefs,/es/allies?type=chef,301,exact,1,1,import,0,', $exported);
    }

    #[Test]
    public function importa_csv_sin_encabezado_con_columnas_por_posicion(): void
    {
        $report = $this->service(ImportRedirects::class)->execute(new ImportRedirectsInput($this->editor, "/contact/,/es/legal/privacy,302\n/team,/es/nosotros\n"))->unwrap();

        $this->assertSame([2, 0, []], [$report->created, $report->skipped, $report->errors]);
        $this->assertSame(302, (int) DB::table('redirects')->where('source_path', '/contact')->value('status_code'));
    }

    #[Test]
    public function la_instantanea_ordena_las_reglas_y_cambia_de_version(): void
    {
        $snapshot = $this->service(GetRedirectSnapshot::class);
        $empty = $snapshot->execute();
        $this->create('^/x/(.*)$', '/es/$1', type: RedirectMatchType::Regex)->unwrap();
        $this->create('/docs', '/es/docs', type: RedirectMatchType::Prefix)->unwrap();
        $this->create('/docs/api/v1', '/es/api', type: RedirectMatchType::Prefix)->unwrap();
        $this->create('/z', '/es')->unwrap();
        $this->create('/apagada', '/es')->unwrap();
        DB::table('redirects')->where('source_path', '/apagada')->update(['is_active' => false]);

        $current = $snapshot->execute();

        $this->assertNotSame($empty->version, $current->version);
        $this->assertSame(['/z', '/docs/api/v1', '/docs', '^/x/(.*)$'], array_map(static fn (RedirectRule $r): string => $r->sourcePath, $current->rules));
        $this->assertSame($current->version, $snapshot->execute()->version, 'Sin cambios, la misma versión');
    }

    #[Test]
    public function el_monitor_de_404_cuenta_visitas_ignora_bots_y_crea_redirecciones(): void
    {
        $record = $this->service(RecordNotFound::class);

        $this->assertTrue($record->execute(new RecordNotFoundInput('/Our-Chefs/?utm=x', null, 'https://www.google.com/search?q=chef')));
        $this->assertTrue($record->execute(new RecordNotFoundInput('/our-chefs', Locale::Es)));
        $this->assertFalse($record->execute(new RecordNotFoundInput('/wp-login.php')));

        $row = DB::table('not_found_log')->first();
        $this->assertNotNull($row);
        $this->assertSame(['/our-chefs', 2, 'www.google.com', 'es', 'open'], [$row->path, (int) $row->hits, $row->referrer_host, $row->locale, $row->status]);
        $this->assertSame(1, DB::table('not_found_log')->count());

        $id = (int) $row->id;
        $this->service(UpdateNotFound::class)->execute(new UpdateNotFoundInput($this->editor, $id, NotFoundStatus::Ignored))->unwrap();
        $this->assertSame('ignored', DB::table('not_found_log')->where('id', $id)->value('status'));
        $this->assertSame('invalid_status', $this->service(UpdateNotFound::class)->execute(new UpdateNotFoundInput($this->editor, $id, NotFoundStatus::Redirected))->error()->details['reason']);

        $redirectId = $this->service(RedirectNotFound::class)->execute(new RedirectNotFoundInput($this->editor, $id, '/es/allies?type=chef'))->unwrap();
        $this->assertSame(['redirected', $redirectId], [DB::table('not_found_log')->where('id', $id)->value('status'), DB::table('not_found_log')->where('id', $id)->value('redirect_id')]);
        $this->assertSame('/our-chefs', DB::table('redirects')->where('id', $redirectId)->value('source_path'));
        $this->assertSame('not_found', $this->service(RedirectNotFound::class)->execute(new RedirectNotFoundInput($this->editor, 999, '/es'))->error()->errorCode->value);
    }
}
