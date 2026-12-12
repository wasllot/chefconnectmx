<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Dev;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Infrastructure\Mail\Outbox;
use App\Infrastructure\Mail\OutboxMessage;
use DateTimeZone;
use Illuminate\Http\JsonResponse;

/**
 * `GET /api/v1/dev/outbox` (solo desarrollo; el middleware `EnsureDevTools` responde 404 en cualquier otro caso): los correos que
 * la aplicación "envió" con `MAIL_MAILER=outbox`, los más recientes primero (máximo 100).
 */
final class OutboxController extends Controller
{
    private const LIMIT = 100;

    public function __invoke(Outbox $outbox): JsonResponse
    {
        return ApiResponse::data(array_map(static fn (OutboxMessage $message): array => [
            'id' => $message->id,
            'to' => $message->to,
            'subject' => $message->subject,
            'text' => $message->text,
            'html' => $message->html,
            'createdAt' => $message->createdAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
        ], $outbox->latest(self::LIMIT)));
    }
}
