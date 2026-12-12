<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\FileStorage;
use App\Application\Ports\TranslationService;
use App\Infrastructure\Persistence\MySqlAllyStudioRepository;
use App\Infrastructure\Storage\LaravelFileStorage;
use App\Infrastructure\Translation\ClaudeTranslationService;
use App\Infrastructure\Translation\NoTranslationService;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Estudio del aliado: repositorio del estudio, almacenamiento de archivos y traducción asistida.
 *
 * Los enlaces de este archivo los fijó la fundación con los nombres de clase acordados en docs/BACKEND-LARAVEL.md: quien implemente
 * un adaptador crea la clase con ESE nombre (o ajusta aquí su construcción si necesita parámetros de configuración).
 */
final class StudioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AllyStudioRepository::class, MySqlAllyStudioRepository::class);
        $this->app->singleton(FileStorage::class, LaravelFileStorage::class);

        // Sin ANTHROPIC_API_KEY el aliado escribe ambos idiomas a mano (la traducción es de mejor esfuerzo).
        $this->app->singleton(TranslationService::class, static fn (Application $app): TranslationService => config('chefconnect.translation.api_key') !== null
            ? $app->make(ClaudeTranslationService::class)
            : $app->make(NoTranslationService::class));
    }
}
