<?php

declare(strict_types=1);

namespace App\Application\UseCases\Support;

use App\Application\Actor;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\Repositories;
use App\Application\Ports\Risk\EmailOutbox;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Risk\EmailDeliveryDetail;
use App\Application\ReadModels\Risk\EmailDeliveryReader;
use App\Application\ReadModels\Risk\EmailDeliveryStatus;
use App\Application\ReadModels\Risk\EmailFilters;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Pantalla «Correos» del administrador (M-07): la bandeja de salida con su estado de entrega, el detalle de cada correo y
 * «Reenviar» para los fallidos (vuelve a la cola con los intentos en cero; queda en la bitácora).
 */
final readonly class EmailDeliveries
{
    public function __construct(
        private EmailDeliveryReader $reader,
        private EmailOutbox $outbox,
        private UnitOfWork $uow,
    ) {}

    /** @return Result<EmailList> */
    public function list(Actor $actor, EmailFilters $filters, PageRequest $page): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }

        return Result::ok(new EmailList($this->reader->page($filters, $page), $this->reader->kinds(), $this->reader->statusCounts()));
    }

    /** @return Result<EmailDeliveryDetail> */
    public function find(Actor $actor, int $id): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $email = $this->reader->find($id);

        return $email === null ? Result::fail(ErrorCode::NotFound, 'El correo no existe') : Result::ok($email);
    }

    /** @return Result<null> */
    public function resend(Actor $actor, int $id): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $email = $this->reader->find($id);
        if ($email === null) {
            return Result::fail(ErrorCode::NotFound, 'El correo no existe');
        }
        if ($email->row->status !== EmailDeliveryStatus::Failed || ! $this->outbox->requeueFailed($id)) {
            return Result::fail(ErrorCode::InvalidTransition, 'Solo se reenvían los correos fallidos');
        }

        $this->uow->run(static fn (Repositories $r) => $r->audit->record(new AuditEntry(
            actorId: $actor->userId,
            action: 'email.resend',
            entity: 'email',
            entityId: (string) $id,
            detail: ['kind' => $email->row->kind, 'attempts' => $email->row->attempts],
        )));

        return Result::ok(null);
    }
}
