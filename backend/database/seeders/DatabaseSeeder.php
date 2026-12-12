<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * `php artisan db:seed` carga solo los datos de referencia (seguro para producción). Para datos de demostración en
 * desarrollo: `php artisan db:seed --class=DemoDataSeeder` (se niega a correr fuera de APP_ENV=local).
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);
        // Valores iniciales del CMS (plantillas SEO, ajustes del sitio, globales): solo inserta lo que falte.
        $this->call(CmsDefaultsSeeder::class);
    }
}
