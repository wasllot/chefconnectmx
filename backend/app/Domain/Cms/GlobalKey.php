<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/** Contenido global del sitio, uno por idioma: encabezado (menú), pie, barra de aviso y datos de contacto (§6.7). */
enum GlobalKey: string
{
    case Header = 'header';
    case Footer = 'footer';
    case Announcement = 'announcement';
    case Contact = 'contact';
}
