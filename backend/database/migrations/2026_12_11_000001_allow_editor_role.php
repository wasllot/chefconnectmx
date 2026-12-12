<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rol `editor` (contenido, medios y SEO; sin dinero, aliados ni reclamaciones): amplía el CHECK de `users.role`.
 *
 * `DROP CONSTRAINT` funciona igual en MariaDB 10.2+ y en MySQL 8.0.19+.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('diner', 'ally', 'admin', 'editor'))");
    }

    public function down(): void
    {
        // Las cuentas de editor vuelven a comensal: sin eso el CHECK anterior no se podría restaurar.
        DB::table('users')->where('role', 'editor')->update(['role' => 'diner']);
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('diner', 'ally', 'admin'))");
    }
};
