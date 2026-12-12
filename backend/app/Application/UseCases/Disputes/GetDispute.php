<?php

declare(strict_types=1);

namespace App\Application\UseCases\Disputes;

use App\Application\Actor;
use App\Application\ReadModels\Risk\DisputeEvidence;
use App\Application\ReadModels\Risk\DisputeReader;
use App\Application\ReadModels\Risk\DisputeRow;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Detalle de un contracargo y su paquete de evidencia (solo el administrador). */
final readonly class GetDispute
{
    public function __construct(private DisputeReader $disputes) {}

    /** @return Result<DisputeRow> */
    public function execute(Actor $actor, string $id): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $dispute = $this->disputes->find($id);

        return $dispute === null ? Result::fail(ErrorCode::NotFound, 'El contracargo no existe') : Result::ok($dispute);
    }

    /**
     * Todo lo que va en el paquete de evidencia (aceptación de T&C, pago, servicio, check-in, alergias, correos, bitácora).
     *
     * @return Result<DisputeEvidence>
     */
    public function evidence(Actor $actor, string $id): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $evidence = $this->disputes->evidence($id);

        return $evidence === null ? Result::fail(ErrorCode::NotFound, 'El contracargo no existe') : Result::ok($evidence);
    }
}
