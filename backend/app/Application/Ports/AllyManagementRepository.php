<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\UserRole;
use App\Domain\Ally\AllyStatus;
use DateTimeImmutable;

/** Aliados: solicitudes de alta, moderación, publicación y avisos por contratación externa. */
interface AllyManagementRepository
{
    public function findByUserId(string $userId): ?AllyAccount;

    public function findById(string $allyId): ?AllyAccount;

    public function slugExists(string $slug): bool;

    public function createApplication(NewAllyApplication $application): void;

    /** Un aliado rechazado vuelve a aplicar: se reemplazan sus datos y documentos y vuelve a "pendiente". */
    public function resubmitApplication(NewAllyApplication $application): void;

    /** Cambia el estatus; al dejar de estar aprobado se despublica el perfil. */
    public function setStatus(string $allyId, AllyStatus $status, ?string $reviewNote, DateTimeImmutable $now): void;

    public function setUserRole(string $userId, UserRole $role): void;

    /** Publica (fecha) o despublica (`null`) el perfil. */
    public function setPublished(string $allyId, ?DateTimeImmutable $publishedAt): void;

    /** Registra un aviso y devuelve cuántos tiene en total. */
    public function addWarning(string $allyId, string $reason, string $registeredBy): int;

    public function countWarnings(string $allyId): int;
}
