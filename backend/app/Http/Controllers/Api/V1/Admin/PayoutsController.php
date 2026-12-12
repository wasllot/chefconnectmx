<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Csv\PayoutsCsv;
use App\Application\Ports\Clock;
use App\Application\ReadModels\AdminReader;
use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutOutput;
use App\Domain\Rules\BusinessRules;
use App\Http\Presenters\AdminPresenter;
use App\Http\Requests\Admin\ExportPayoutsRequest;
use App\Http\Requests\Admin\ListLimitRequest;
use App\Http\Requests\Admin\RegisterPayoutRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Psr\Log\LoggerInterface;

/**
 * Liquidaciones a aliados: lo que ya procede (`GET /admin/payouts/due`), lo registrado (`GET /admin/payouts?limit=`), la
 * exportación contable en CSV (`GET /admin/payouts/export?kind=due|paid`) y el registro de una transferencia (`POST /admin/payouts`).
 */
final class PayoutsController extends AdminController
{
    /** Liquidaciones registradas que muestra el panel si no se pide otro número. */
    private const DEFAULT_LIMIT = 50;

    /** Liquidaciones registradas que entran en la exportación (como el TS). */
    private const EXPORT_LIMIT = 5000;

    /** Marca de orden de bytes UTF-8: Excel la necesita para leer bien los acentos. */
    private const UTF8_BOM = "\xEF\xBB\xBF";

    protected static function readActions(): array
    {
        return ['due', 'index', 'export'];
    }

    public function due(AdminReader $admin, Clock $clock, BusinessRules $rules): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list(
            $admin->listDuePayouts($clock->now(), $rules->payoutDelayHours),
            AdminPresenter::duePayout(...),
        ));
    }

    public function index(ListLimitRequest $request, AdminReader $admin): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list(
            $admin->listPayouts($request->limit(self::DEFAULT_LIMIT)),
            AdminPresenter::payout(...),
        ));
    }

    /**
     * CSV con BOM UTF-8 y `Content-Disposition: attachment; filename="liquidaciones-{kind}-{YYYY-MM-DD}.csv"` (fecha UTC del reloj,
     * como `toISOString().slice(0, 10)` del TS). Siempre responde el archivo, aunque el cliente pida JSON. Queda en el log quién
     * exportó.
     */
    public function export(ExportPayoutsRequest $request, AdminReader $admin, Clock $clock, BusinessRules $rules, LoggerInterface $logger): Response
    {
        $kind = $request->kind();
        $now = $clock->now();
        $csv = $kind === 'due'
            ? PayoutsCsv::due($admin->listDuePayouts($now, $rules->payoutDelayHours))
            : PayoutsCsv::paid($admin->listPayouts(self::EXPORT_LIMIT));
        $logger->info('Exportación de liquidaciones', ['kind' => $kind, 'adminId' => ActorResolver::from($request)->userId]);

        $date = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');

        return new Response(self::UTF8_BOM.$csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"liquidaciones-{$kind}-{$date}.csv\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    public function store(RegisterPayoutRequest $request, RegisterPayout $registerPayout): JsonResponse
    {
        return ApiResponse::result(
            $registerPayout->execute($request->toInput(ActorResolver::from($request))),
            static fn (RegisterPayoutOutput $output): array => AdminPresenter::registeredPayout($output),
        );
    }
}
