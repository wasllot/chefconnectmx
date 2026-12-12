<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

/** Foto guardada (`{ path }` del TS): ruta relativa dentro del bucket público `ally-media`. */
final readonly class SavedPhoto
{
    public function __construct(public string $path) {}
}
