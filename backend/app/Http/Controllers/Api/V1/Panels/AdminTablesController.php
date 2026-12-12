<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Panels;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\BookingTimeline;
use App\Application\ReadModels\Panels\Page;
use App\Application\UseCases\Panels\Admin\AdminTableCsv;
use App\Application\UseCases\Panels\Admin\BookingTimelineInput;
use App\Application\UseCases\Panels\Admin\GetBookingTimeline;
use App\Application\UseCases\Panels\Admin\ListAdminTable;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Panels\AdminPanelPresenter;
use App\Http\Presenters\Panels\CsvFile;
use App\Http\Requests\Panels\AdminTableRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Psr\Log\LoggerInterface;

/**
 * Tablas del administrador (`GET /panel/admin/{tabla}`), su exportación CSV (`/export`) y la línea de tiempo de una reserva
 * (`GET /panel/admin/bookings/{folio}/timeline`). La autorización es del caso de uso.
 */
final class AdminTablesController extends Controller
{
    public function index(AdminTableRequest $request, ListAdminTable $list): JsonResponse
    {
        return ApiResponse::result(
            $list->execute($request->toInput(ActorResolver::from($request))),
            static fn (Page $page): array => AdminPanelPresenter::page($page),
        );
    }

    /** CSV con los mismos filtros (hasta 10 000 filas). Queda en el log quién exportó qué. */
    public function export(AdminTableRequest $request, ListAdminTable $list, Clock $clock, LoggerInterface $logger): JsonResponse|Response
    {
        $actor = ActorResolver::from($request);
        $input = $request->toInput($actor, export: true);
        $result = $list->execute($input);
        if ($result->isErr()) {
            return ApiResponse::domainError($result->error());
        }
        $logger->info('Exportación del panel', ['table' => $input->table->value, 'adminId' => $actor->userId]);

        return CsvFile::download(AdminTableCsv::of($input->table, $result->value()->items), $input->table->value, $clock->now());
    }

    public function timeline(Request $request, GetBookingTimeline $timeline, string $folio): JsonResponse
    {
        return ApiResponse::result(
            $timeline->execute(new BookingTimelineInput(ActorResolver::from($request), $folio)),
            static fn (BookingTimeline $value): array => AdminPanelPresenter::timeline($value),
        );
    }
}
