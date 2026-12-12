<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Panels;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AllySummary;
use App\Application\UseCases\Panels\Ally\AllyCalendar;
use App\Application\UseCases\Panels\Ally\AllyEarnings;
use App\Application\UseCases\Panels\Ally\AllyEarningsCsv;
use App\Application\UseCases\Panels\Ally\AllyPanelInput;
use App\Application\UseCases\Panels\Ally\AllyReviews;
use App\Application\UseCases\Panels\Ally\AllyStats;
use App\Application\UseCases\Panels\Ally\AllyToday;
use App\Application\UseCases\Panels\Ally\GetAllyCalendar;
use App\Application\UseCases\Panels\Ally\GetAllyEarnings;
use App\Application\UseCases\Panels\Ally\GetAllyStats;
use App\Application\UseCases\Panels\Ally\GetAllySummary;
use App\Application\UseCases\Panels\Ally\GetAllyToday;
use App\Application\UseCases\Panels\Ally\ListAllyReviews;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Panels\AllyPanelPresenter;
use App\Http\Presenters\Panels\CsvFile;
use App\Http\Requests\Panels\AllyReviewsRequest;
use App\Http\Requests\Panels\CalendarRequest;
use App\Http\Requests\Panels\PanelRangeRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Panel del aliado: `GET /panel/ally/{summary,today,calendar,earnings,earnings/export,stats,reviews}`. El aliado ve el suyo; el
 * administrador, el de cualquiera con `?allyId=`. La autorización es del caso de uso.
 */
final class AllyPanelController extends Controller
{
    public function summary(PanelRangeRequest $request, GetAllySummary $summary): JsonResponse
    {
        return ApiResponse::result(
            $summary->execute(new AllyPanelInput(ActorResolver::from($request), $request->allyId())),
            static fn (AllySummary $value): array => AllyPanelPresenter::summary($value),
        );
    }

    public function today(PanelRangeRequest $request, GetAllyToday $today): JsonResponse
    {
        return ApiResponse::result(
            $today->execute(new AllyPanelInput(ActorResolver::from($request), $request->allyId())),
            static fn (AllyToday $value): array => AllyPanelPresenter::today($value),
        );
    }

    public function calendar(CalendarRequest $request, GetAllyCalendar $calendar): JsonResponse
    {
        return ApiResponse::result(
            $calendar->execute(new AllyPanelInput(ActorResolver::from($request), $request->allyId(), $request->from(), $request->to())),
            static fn (AllyCalendar $value): array => AllyPanelPresenter::calendar($value),
        );
    }

    public function earnings(PanelRangeRequest $request, GetAllyEarnings $earnings): JsonResponse
    {
        return ApiResponse::result(
            $earnings->execute(self::input($request)),
            static fn (AllyEarnings $value): array => AllyPanelPresenter::earnings($value),
        );
    }

    public function earningsExport(PanelRangeRequest $request, GetAllyEarnings $earnings, Clock $clock): JsonResponse|Response
    {
        $result = $earnings->execute(self::input($request));
        if ($result->isErr()) {
            return ApiResponse::domainError($result->error());
        }

        return CsvFile::download(AllyEarningsCsv::of($result->value()), 'earnings', $clock->now());
    }

    public function stats(PanelRangeRequest $request, GetAllyStats $stats): JsonResponse
    {
        return ApiResponse::result(
            $stats->execute(self::input($request)),
            static fn (AllyStats $value): array => AllyPanelPresenter::stats($value),
        );
    }

    public function reviews(AllyReviewsRequest $request, ListAllyReviews $reviews): JsonResponse
    {
        return ApiResponse::result(
            $reviews->execute($request->toInput(ActorResolver::from($request))),
            static fn (AllyReviews $value): array => AllyPanelPresenter::reviews($value),
        );
    }

    private static function input(PanelRangeRequest $request): AllyPanelInput
    {
        return new AllyPanelInput(ActorResolver::from($request), $request->allyId(), $request->from(), $request->to());
    }
}
