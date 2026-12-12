<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Una acción sensible para la bitácora (RF-17). */
final readonly class AuditEntry
{
    /**
     * @param  ?string  $actorId  Quién la hizo (`null` si fue el sistema: webhook, tarea programada).
     * @param  array<string, mixed>  $detail  Datos adicionales serializables a JSON.
     */
    public function __construct(
        public ?string $actorId,
        public string $action,
        public string $entity,
        public string $entityId,
        public array $detail = [],
    ) {}
}
