<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/** Cada tiempo del paquete es "todo incluido" o "elige N de M platillos" (RF-04). */
enum CourseMode: string
{
    case AllIncluded = 'all_included';
    case ChooseN = 'choose_n';
}
