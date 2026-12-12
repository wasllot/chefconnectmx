<?php

declare(strict_types=1);

/**
 * Router del servidor de desarrollo de PHP. Equivale a `php artisan serve`, pero permite arrancar PHP con OPcache (que
 * `artisan serve` no deja pasar), lo que baja cada petición de ~1 s a ~0.1 s en Windows. Desde la raíz del repositorio:
 *
 *   php -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.revalidate_freq=1 \
 *       -S 127.0.0.1:8000 -t backend/public backend/server-dev.php
 *
 * Solo para desarrollo: en Plesk la API corre detrás de Apache/Nginx con PHP-FPM (docs/DEPLOY-PLESK.md).
 */
chdir(__DIR__.'/public');

return require __DIR__.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
