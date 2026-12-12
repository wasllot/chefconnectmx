<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Modelo de Eloquent que existe SOLO para que Sanctum autentique (tokens de acceso). El negocio nunca lo usa: las cuentas se
 * leen y escriben desde `App\Infrastructure` con el _query builder_ y los casos de uso trabajan con `App\Application\Actor`.
 *
 * @property string $id UUID v7 generado por la aplicación.
 * @property string $role diner | ally | admin
 */
final class User extends Authenticatable
{
    use HasApiTokens;

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $hidden = ['password'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
        ];
    }
}
