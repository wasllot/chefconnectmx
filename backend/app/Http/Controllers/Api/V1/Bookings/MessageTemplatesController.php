<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\Ports\StoredMessageTemplate;
use App\Application\UseCases\Bookings\DeleteMessageTemplate;
use App\Application\UseCases\Bookings\ListMessageTemplates;
use App\Application\UseCases\Bookings\SaveMessageTemplate;
use App\Http\Controllers\Controller;
use App\Http\Presenters\OperationsPresenter;
use App\Http\Requests\Bookings\MessageTemplateRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Plantillas de mensaje del aliado (A-02): `GET|POST /ally/message-templates`, `PUT|DELETE /ally/message-templates/{id}`. Solo el
 * aliado dueño; la plantilla de otro aliado es `404`.
 */
final class MessageTemplatesController extends Controller
{
    public function index(Request $request, ListMessageTemplates $list): JsonResponse
    {
        return ApiResponse::result(
            $list->execute(ActorResolver::from($request)),
            /** @param list<StoredMessageTemplate> $templates */
            static fn (array $templates): array => OperationsPresenter::templates($templates),
        );
    }

    public function store(MessageTemplateRequest $request, SaveMessageTemplate $save): JsonResponse
    {
        return ApiResponse::result(
            $save->execute($request->toInput(ActorResolver::from($request), null)),
            static fn (string $id): array => ['id' => $id],
            201,
        );
    }

    public function update(string $id, MessageTemplateRequest $request, SaveMessageTemplate $save): JsonResponse
    {
        return ApiResponse::result(
            $save->execute($request->toInput(ActorResolver::from($request), strtolower($id))),
            static fn (string $id): array => ['id' => $id],
        );
    }

    public function destroy(string $id, Request $request, DeleteMessageTemplate $delete): JsonResponse
    {
        return ApiResponse::result($delete->execute(ActorResolver::from($request), strtolower($id)));
    }
}
