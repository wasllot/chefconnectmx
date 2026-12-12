<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Límite transaccional: todo lo que ocurra dentro de `run` se confirma o se revierte junto. */
interface UnitOfWork
{
    /**
     * Ejecuta `$work` dentro de una transacción. Si lanza una excepción se revierte todo; si devuelve un `Result` de error el
     * caso de uso decide (los casos de uso devuelven el `Err` y la transacción se confirma sin cambios: no escriben antes de
     * validar).
     *
     * @template T
     *
     * @param  callable(Repositories): T  $work
     * @return T
     */
    public function run(callable $work): mixed;
}
