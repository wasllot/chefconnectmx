<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Ports\AccessTokenIssuer;
use App\Application\Ports\AccountRepository;
use App\Application\Ports\AuthLinkNotifier;
use App\Application\Ports\EmailLinkRepository;
use App\Application\Ports\PasswordHasher;
use App\Application\Ports\UserDirectory;
use App\Application\ReadModels\CatalogReader;
use App\Application\UseCases\Identity\IdentitySettings;
use App\Infrastructure\Auth\LaravelPasswordHasher;
use App\Infrastructure\Auth\MySqlAccountRepository;
use App\Infrastructure\Auth\MySqlEmailLinkRepository;
use App\Infrastructure\Auth\SanctumAccessTokenIssuer;
use App\Infrastructure\Mail\EmailAuthLinkNotifier;
use App\Infrastructure\Persistence\MySqlCatalogReader;
use App\Infrastructure\Persistence\MySqlUserDirectory;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Support\ServiceProvider;

/**
 * Catálogo y cuentas: lector del catálogo, directorio de usuarios y servicios de identidad (registro, sesión, enlaces del correo).
 *
 * Los enlaces de este archivo los fijó la fundación con los nombres de clase acordados en docs/BACKEND-LARAVEL.md: quien implemente
 * un adaptador crea la clase con ESE nombre (o ajusta aquí su construcción si necesita parámetros de configuración).
 */
final class CatalogIdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CatalogReader::class, MySqlCatalogReader::class);
        $this->app->singleton(UserDirectory::class, MySqlUserDirectory::class);

        // Cuentas y sesión (casos de uso de App\Application\UseCases\Identity).
        $this->app->singleton(AccountRepository::class, MySqlAccountRepository::class);
        $this->app->singleton(EmailLinkRepository::class, MySqlEmailLinkRepository::class);
        $this->app->singleton(PasswordHasher::class, LaravelPasswordHasher::class);
        $this->app->singleton(AccessTokenIssuer::class, SanctumAccessTokenIssuer::class);
        $this->app->singleton(AuthLinkNotifier::class, EmailAuthLinkNotifier::class);

        // Se arma en cada resolución (no es singleton) para que un cambio de configuración en las pruebas surta efecto.
        $this->app->bind(IdentitySettings::class, static function (): IdentitySettings {
            /** @var array{require_email_verification: bool, email_link_ttl_minutes: int} $auth */
            $auth = config('chefconnect.auth');

            return new IdentitySettings(
                termsVersion: (string) config('chefconnect.terms_version'),
                privacyVersion: (string) config('chefconnect.privacy_version'),
                requireEmailVerification: (bool) $auth['require_email_verification'],
                emailLinkTtlMinutes: (int) $auth['email_link_ttl_minutes'],
                frontendUrl: rtrim((string) config('chefconnect.frontend_url'), '/'),
            );
        });
    }

    public function boot(): void
    {
        // Las contraseñas llegan tal cual: el recorte global de espacios ya excluye `password`, falta la nueva contraseña.
        TrimStrings::except(['newPassword']);
    }
}
