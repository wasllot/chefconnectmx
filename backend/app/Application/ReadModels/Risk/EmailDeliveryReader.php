<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PageRequest;

/** Lectura de la bandeja de salida de correos (M-07). */
interface EmailDeliveryReader
{
    /**
     * Los más recientes primero; `q` busca en destinatario y asunto.
     *
     * @return Page<EmailDeliveryRow>
     */
    public function page(EmailFilters $filters, PageRequest $page): Page;

    public function find(int $id): ?EmailDeliveryDetail;

    /**
     * Tipos de aviso que existen en la bandeja (para el filtro), en orden alfabético.
     *
     * @return list<string>
     */
    public function kinds(): array;

    /**
     * Cuántos correos hay en cada estado.
     *
     * @return array<string, int> clave = valor de `EmailDeliveryStatus`
     */
    public function statusCounts(): array;
}
