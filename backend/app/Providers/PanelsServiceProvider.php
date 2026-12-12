<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\ReadModels\Panels\BookingCohortReader;
use App\Application\UseCases\Panels\Admin\AttendanceAlertLog;
use App\Application\UseCases\Panels\Admin\OperationsNotifier;
use App\Application\UseCases\Panels\Admin\UserRoleStore;
use App\Infrastructure\Mail\EmailOperationsNotifier;
use App\Infrastructure\Persistence\Panels\MySqlAdminPanelReader;
use App\Infrastructure\Persistence\Panels\MySqlAllyPanelReader;
use App\Infrastructure\Persistence\Panels\MySqlAttendanceAlertLog;
use App\Infrastructure\Persistence\Panels\MySqlBookingCohortReader;
use App\Infrastructure\Persistence\Panels\MySqlUserRoleStore;
use Illuminate\Support\ServiceProvider;

/**
 * Paneles: lectores de listados paginados, estadísticas, calendario y ganancias, usuarios y roles, y los avisos al equipo de la
 * cola de trabajo (asistencia sin confirmar).
 *
 * Enlaza aquí los puertos de esta área con sus adaptadores. No edites el proveedor de otra área. Los casos de uso
 * (`App\Application\UseCases\Panels\**`) los autoconstruye Laravel por sus tipos.
 */
final class PanelsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AdminPanelReader::class, MySqlAdminPanelReader::class);
        $this->app->singleton(AllyPanelReader::class, MySqlAllyPanelReader::class);
        $this->app->singleton(BookingCohortReader::class, MySqlBookingCohortReader::class);
        $this->app->singleton(UserRoleStore::class, MySqlUserRoleStore::class);
        $this->app->singleton(AttendanceAlertLog::class, MySqlAttendanceAlertLog::class);
        $this->app->singleton(OperationsNotifier::class, EmailOperationsNotifier::class);
    }
}
