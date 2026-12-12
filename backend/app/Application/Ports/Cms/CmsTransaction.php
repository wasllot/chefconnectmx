<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/**
 * Límite transaccional del CMS: lo que ocurra dentro de `run` se confirma o se revierte junto (todos los repositorios del CMS
 * comparten la conexión). `$work` no debe tener efectos fuera de la base de datos (avisos al front, archivos): van después.
 */
interface CmsTransaction
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function run(callable $work): mixed;
}
