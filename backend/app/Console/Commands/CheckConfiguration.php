<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * `php artisan chefconnect:check` — revisa que la configuración sea la de un servidor listo para producción (equivale a la
 * validación de entorno del front anterior, que se negaba a arrancar sin las variables obligatorias). Sale con código 1 si hay
 * algún error; las advertencias no cuentan. Córrelo después de cada despliegue.
 */
final class CheckConfiguration extends Command
{
    protected $signature = 'chefconnect:check {--strict : Trata las advertencias como errores}';

    protected $description = 'Verifica la configuración de producción (base de datos, pagos, correo, HTTPS, APP_KEY…)';

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    public function handle(): int
    {
        $this->checkApp();
        $this->checkDatabase();
        $this->checkPayments();
        $this->checkMail();
        $this->checkStorage();

        foreach ($this->warnings as $warning) {
            $this->components->warn($warning);
        }
        foreach ($this->errors as $error) {
            $this->components->error($error);
        }

        if ($this->errors === [] && ($this->warnings === [] || ! $this->option('strict'))) {
            $this->components->info('Configuración correcta.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }

    private function checkApp(): void
    {
        $production = app()->isProduction();

        if ((string) config('app.key') === '') {
            $this->errors[] = 'APP_KEY está vacía (php artisan key:generate). Cifra CURP, RFC y CLABE: respáldala; sin ella esos datos no se pueden leer.';
        }
        if ($production && config('app.debug')) {
            $this->errors[] = 'APP_DEBUG=true en producción: expone trazas y variables. Ponlo en false.';
        }
        if ($production && ! str_starts_with((string) config('app.url'), 'https://')) {
            $this->errors[] = 'APP_URL debe usar https en producción.';
        }
        if ($production && ! str_starts_with((string) config('chefconnect.frontend_url'), 'https://')) {
            $this->errors[] = 'FRONTEND_URL debe usar https en producción (va en los enlaces de los correos).';
        }
        if ($production && ! config('chefconnect.auth.require_email_verification')) {
            $this->warnings[] = 'AUTH_REQUIRE_EMAIL_VERIFICATION=false: cualquiera puede registrarse con un correo que no es suyo.';
        }
        if ($production && config('chefconnect.dev_tools')) {
            $this->errors[] = 'DEV_TOOLS=true en producción: apágalo.';
        }
        if (config('queue.default') === 'sync') {
            $this->warnings[] = 'QUEUE_CONNECTION=sync: los correos se envían dentro de la petición. Usa `database` y el planificador (ver docs/DEPLOY-PLESK.md).';
        }
    }

    private function checkDatabase(): void
    {
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            $this->errors[] = 'No se puede conectar a la base de datos: '.$e->getMessage();

            return;
        }

        $version = (string) (DB::selectOne('select version() as v')->v ?? '');
        $this->components->twoColumnDetail('Base de datos', $version);

        $pending = collect(app('migrator')->getMigrationFiles(database_path('migrations')))->keys();
        $ran = DB::table(config('database.migrations.table', 'migrations'))->pluck('migration');
        $missing = $pending->diff($ran);
        if ($missing->isNotEmpty()) {
            $this->errors[] = 'Hay migraciones sin aplicar ('.$missing->count().'): php artisan migrate --force';
        }

        if (DB::table('zones')->count() === 0) {
            $this->errors[] = 'Faltan los datos de referencia: php artisan db:seed --force';
        }
    }

    private function checkPayments(): void
    {
        $production = app()->isProduction();
        $driver = (string) config('chefconnect.payments.driver');

        if ($driver === 'simulated' && $production) {
            $this->errors[] = 'PAYMENTS_DRIVER=simulated en producción: los pagos no son reales.';
        }
        if ($driver === 'mercadopago') {
            if (! config('chefconnect.payments.mercadopago.access_token')) {
                $this->errors[] = 'Falta MERCADOPAGO_ACCESS_TOKEN.';
            }
            if (! config('chefconnect.payments.mercadopago.webhook_secret')) {
                $this->errors[] = 'Falta MERCADOPAGO_WEBHOOK_SECRET: sin él no se puede validar la firma del webhook.';
            }
        }
    }

    private function checkMail(): void
    {
        $mailer = (string) config('mail.default');
        if (app()->isProduction() && in_array($mailer, ['outbox', 'log', 'array'], true)) {
            $this->errors[] = "MAIL_MAILER={$mailer} en producción: los correos no saldrían. Usa smtp.";
        }
        if ($mailer === 'smtp' && ! config('mail.mailers.smtp.host')) {
            $this->errors[] = 'MAIL_MAILER=smtp pero falta MAIL_HOST.';
        }
    }

    private function checkStorage(): void
    {
        foreach ([storage_path('app'), storage_path('logs'), storage_path('framework')] as $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                $this->errors[] = "No se puede escribir en {$path}: revisa los permisos del usuario del sitio.";
            }
        }
        if (! file_exists(public_path('storage'))) {
            $this->warnings[] = 'Falta el enlace public/storage (php artisan storage:link): las fotos de los aliados no se verían.';
        }
    }
}
