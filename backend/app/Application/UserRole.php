<?php

declare(strict_types=1);

namespace App\Application;

/** Rol de una cuenta. Aliados, editores y administradores los asigna el equipo; toda cuenta nueva nace como comensal. */
enum UserRole: string
{
    case Diner = 'diner';
    case Ally = 'ally';
    case Admin = 'admin';
    /** Contenido, medios y SEO del sitio; sin acceso a dinero, aliados ni reclamaciones. */
    case Editor = 'editor';
}
