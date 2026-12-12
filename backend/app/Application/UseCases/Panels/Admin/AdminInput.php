<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Actor;

/** Petición del administrador sin más datos que quién la hace. */
final readonly class AdminInput
{
    public function __construct(public Actor $actor) {}
}
