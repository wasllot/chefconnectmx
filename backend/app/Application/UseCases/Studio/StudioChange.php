<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

/** Resultado de un cambio del panel que puede dejar el perfil incompleto (`{ unpublished }` del TS). */
final readonly class StudioChange
{
    /**
     * @param  bool  $unpublished  El perfil estaba publicado y el cambio lo dejó incompleto: se despublicó.
     */
    public function __construct(public bool $unpublished) {}
}
