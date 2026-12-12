<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsBlockRepository;
use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\CmsTemplateRepository;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\HtmlSanitizer;
use App\Application\Ports\Cms\ImageProcessor;
use App\Application\Ports\Cms\MediaFolderRepository;
use App\Application\Ports\Cms\MediaQueries;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\NotFoundLog;
use App\Application\Ports\Cms\PageLinkRepository;
use App\Application\Ports\Cms\PageRepository;
use App\Application\Ports\Cms\PreviewTokens;
use App\Application\Ports\Cms\RedirectRepository;
use App\Application\Ports\Cms\RevalidationNotifier;
use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Application\Ports\Cms\SeoQueries;
use App\Application\Ports\Cms\SeoSettingsRepository;
use App\Application\Ports\Cms\SeoTemplateRepository;
use App\Application\Ports\Cms\SiteGlobalRepository;
use App\Application\UseCases\Cms\CmsSettings;
use App\Domain\Cms\BlockCatalog;
use App\Domain\Cms\ContentLimits;
use App\Domain\Cms\ContentValidator;
use App\Domain\Cms\ReservedSegments;
use App\Infrastructure\Cms\HmacPreviewTokens;
use App\Infrastructure\Cms\PurifierHtmlSanitizer;
use App\Infrastructure\Cms\QueuedRevalidationNotifier;
use App\Infrastructure\Media\InterventionImageProcessor;
use App\Infrastructure\Persistence\Cms\MySqlCmsBlockRepository;
use App\Infrastructure\Persistence\Cms\MySqlCmsQueries;
use App\Infrastructure\Persistence\Cms\MySqlCmsTemplateRepository;
use App\Infrastructure\Persistence\Cms\MySqlCmsTransaction;
use App\Infrastructure\Persistence\Cms\MySqlMediaFolderRepository;
use App\Infrastructure\Persistence\Cms\MySqlMediaRepository;
use App\Infrastructure\Persistence\Cms\MySqlNotFoundLog;
use App\Infrastructure\Persistence\Cms\MySqlPageLinkRepository;
use App\Infrastructure\Persistence\Cms\MySqlPageRepository;
use App\Infrastructure\Persistence\Cms\MySqlRedirectRepository;
use App\Infrastructure\Persistence\Cms\MySqlSeoMetaRepository;
use App\Infrastructure\Persistence\Cms\MySqlSeoQueries;
use App\Infrastructure\Persistence\Cms\MySqlSeoSettingsRepository;
use App\Infrastructure\Persistence\Cms\MySqlSeoTemplateRepository;
use App\Infrastructure\Persistence\Cms\MySqlSiteGlobalRepository;
use App\Infrastructure\Seo\CatalogSeoEntityDirectory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Contenido: páginas del builder, versiones, globales, medios, SEO y redirecciones.
 *
 * Enlaza aquí los puertos de esta área con sus adaptadores. No edites el proveedor de otra área.
 */
final class CmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CmsTransaction::class, MySqlCmsTransaction::class);
        $this->app->singleton(MySqlPageRepository::class);
        $this->app->singleton(PageRepository::class, MySqlPageRepository::class);
        $this->app->singleton(CmsQueries::class, MySqlCmsQueries::class);
        $this->app->singleton(SiteGlobalRepository::class, MySqlSiteGlobalRepository::class);
        $this->app->singleton(CmsBlockRepository::class, MySqlCmsBlockRepository::class);
        $this->app->singleton(CmsTemplateRepository::class, MySqlCmsTemplateRepository::class);
        $this->app->singleton(PageLinkRepository::class, MySqlPageLinkRepository::class);

        $this->app->singleton(MySqlMediaRepository::class);
        $this->app->singleton(MediaRepository::class, MySqlMediaRepository::class);
        $this->app->singleton(MediaQueries::class, MySqlMediaRepository::class);
        $this->app->singleton(MediaFolderRepository::class, MySqlMediaFolderRepository::class);
        $this->app->singleton(ImageProcessor::class, InterventionImageProcessor::class);
        $this->app->singleton(HtmlSanitizer::class, PurifierHtmlSanitizer::class);

        $this->app->singleton(SeoMetaRepository::class, MySqlSeoMetaRepository::class);
        $this->app->singleton(SeoTemplateRepository::class, MySqlSeoTemplateRepository::class);
        $this->app->singleton(SeoSettingsRepository::class, MySqlSeoSettingsRepository::class);
        $this->app->singleton(RedirectRepository::class, MySqlRedirectRepository::class);
        $this->app->singleton(NotFoundLog::class, MySqlNotFoundLog::class);
        $this->app->singleton(SeoQueries::class, MySqlSeoQueries::class);
        $this->app->singleton(SeoEntityDirectory::class, CatalogSeoEntityDirectory::class);

        // Se arman en cada resolución (no son singletons) para que un cambio de configuración en las pruebas surta efecto.
        $this->app->bind(CmsSettings::class, static fn (): CmsSettings => self::settings());
        $this->app->bind(ContentValidator::class, static fn (): ContentValidator => new ContentValidator(self::catalog(), self::limits()));
        $this->app->bind(RevalidationNotifier::class, static fn (Application $app): RevalidationNotifier => new QueuedRevalidationNotifier(
            $app->make(Dispatcher::class),
            $app->make(Clock::class),
            $app->make(LoggerInterface::class),
            (string) config('chefconnect.frontend_url'),
            self::optionalString(config('chefconnect.cms.revalidate_secret')),
        ));
        $this->app->bind(PreviewTokens::class, static fn (): PreviewTokens => new HmacPreviewTokens(
            self::optionalString(config('chefconnect.cms.preview_secret'))
                ?? hash_hmac('sha256', 'cms-preview-tokens', (string) config('app.key')),
        ));
    }

    public function boot(): void
    {
        // El contenido del builder y de los globales se guarda tal cual lo manda el editor: sin recortar espacios ni convertir
        // "" en null dentro del JSON (cambiaría los textos y su huella). Los campos sueltos los normaliza el caso de uso.
        $keepContent = static fn (Request $request): bool => $request->is('api/v1/admin/cms/*');
        TrimStrings::skipWhen($keepContent);
        ConvertEmptyStringsToNull::skipWhen($keepContent);

        // `POST /cms/not-found` lo llama el servidor del front (con clave de servicio): límite por IP y por ruta reportada.
        RateLimiter::for('cms-not-found', static fn (Request $request): array => [
            Limit::perMinute(600)->by('ip:'.$request->ip()),
            Limit::perMinute(30)->by('path:'.sha1((string) $request->input('path'))),
        ]);

        // Publicación y despublicación programadas (cada minuto, dentro del `schedule:run` de Plesk).
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('cms:publish-scheduled')->everyMinute()->withoutOverlapping(5);
        });
    }

    private static function settings(): CmsSettings
    {
        $frontendUrl = rtrim((string) config('chefconnect.frontend_url'), '/');
        $hosts = [strtolower((string) parse_url($frontendUrl, PHP_URL_HOST))];
        foreach ((array) config('chefconnect.cms.site_hosts', []) as $host) {
            $hosts[] = strtolower(trim((string) $host));
        }
        $reserved = array_values(array_map('strval', (array) config('cms.reserved_segments', [])));
        $editable = array_values(array_map('strval', (array) config('cms.editable_paths', [])));

        return new CmsSettings(
            frontendUrl: $frontendUrl,
            siteHosts: array_values(array_unique(array_filter($hosts))),
            reservedSegments: $reserved === [] ? ReservedSegments::ALL : $reserved,
            puckVersion: (string) config('cms.puck_version', '0.24.2'),
            maxUploadBytes: max(1, (int) config('chefconnect.cms.max_upload_mb', 10)) * 1024 * 1024,
            previewTtlMinutes: max(1, min(30, (int) config('chefconnect.cms.preview_ttl_minutes', 30))),
            catalog: self::catalog(),
            editablePaths: $editable === [] ? ReservedSegments::EDITABLE_PATHS : $editable,
        );
    }

    private static function catalog(): BlockCatalog
    {
        /** @var array<string, list<string>> $richText */
        $richText = (array) config('cms.rich_text', []);

        return new BlockCatalog(
            types: array_values(array_map('strval', (array) config('cms.blocks', []))),
            richText: $richText,
            embedHosts: array_values(array_map(static fn (mixed $host): string => strtolower((string) $host), (array) config('cms.embed_hosts', []))),
        );
    }

    private static function limits(): ContentLimits
    {
        return new ContentLimits(
            maxBytes: (int) config('cms.limits.max_bytes', 524288),
            maxDepth: (int) config('cms.limits.max_depth', 8),
            maxNodes: (int) config('cms.limits.max_nodes', 600),
            maxStringLength: (int) config('cms.limits.max_string_length', 5000),
            maxRichTextLength: (int) config('cms.limits.max_rich_text_length', 60000),
        );
    }

    private static function optionalString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
