<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

/** Paquete guardado (`{ packageId }` del TS): el id vigente, que es otro si el paquete tenía reservas y se versionó. */
final readonly class SavedPackage
{
    public function __construct(public string $packageId) {}
}
