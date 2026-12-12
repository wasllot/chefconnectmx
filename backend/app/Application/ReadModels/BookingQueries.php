<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Booking\BookingStatus;

/** Lado de lectura de reservas (consultas para pantallas y correos; no modifican nada). */
interface BookingQueries
{
    public function getViewById(string $id): ?BookingView;

    public function getViewByFolio(string $folio): ?BookingView;

    /**
     * Reservas de un comensal, por fecha de creación descendente (la más reciente primero).
     *
     * @return list<BookingView>
     */
    public function listForDiner(string $dinerId): array;

    /**
     * Reservas del perfil de aliado de esa cuenta (`$allyUserId` es el id del usuario, no del perfil), por fecha del
     * servicio descendente.
     *
     * @return list<BookingView>
     */
    public function listForAllyUser(string $allyUserId): array;

    /** ¿El comensal ya calificó esta reserva? */
    public function hasReview(string $bookingId): bool;

    /**
     * Reservas más recientes por fecha de creación (panel de administración), opcionalmente de un estado.
     *
     * @return list<BookingView>
     */
    public function listRecent(int $limit, ?BookingStatus $status = null): array;
}
