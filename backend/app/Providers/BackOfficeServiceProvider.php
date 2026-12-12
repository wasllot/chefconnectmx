<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AllyManagementRepository;
use App\Application\Ports\ClaimRepository;
use App\Application\Ports\PayoutRepository;
use App\Application\Ports\ReviewRepository;
use App\Application\ReadModels\AdminReader;
use App\Infrastructure\Mail\EmailAccountNotifier;
use App\Infrastructure\Persistence\MySqlAdminReader;
use App\Infrastructure\Persistence\MySqlAllyManagementRepository;
use App\Infrastructure\Persistence\MySqlClaimRepository;
use App\Infrastructure\Persistence\MySqlPayoutRepository;
use App\Infrastructure\Persistence\MySqlReviewRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Administración y postventa: reseñas, reclamaciones, liquidaciones, gestión de aliados, lector de administración y avisos de cuenta.
 *
 * Los enlaces de este archivo los fijó la fundación con los nombres de clase acordados en docs/BACKEND-LARAVEL.md: quien implemente
 * un adaptador crea la clase con ESE nombre (o ajusta aquí su construcción si necesita parámetros de configuración).
 */
final class BackOfficeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReviewRepository::class, MySqlReviewRepository::class);
        $this->app->singleton(ClaimRepository::class, MySqlClaimRepository::class);
        $this->app->singleton(PayoutRepository::class, MySqlPayoutRepository::class);
        $this->app->singleton(AllyManagementRepository::class, MySqlAllyManagementRepository::class);
        $this->app->singleton(AdminReader::class, MySqlAdminReader::class);
        $this->app->singleton(AccountNotifier::class, EmailAccountNotifier::class);
    }
}
