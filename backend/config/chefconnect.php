<?php

declare(strict_types=1);

/**
 * Configuración propia de ChefConnectMX. Todo se lee de variables de entorno aquí y nunca con `env()` en el resto del
 * código (con `php artisan config:cache`, `env()` fuera de `config/` devuelve null).
 *
 * @return array<string, mixed>
 */

/** Las variables vacías de un .env ("FOO=") se tratan como no definidas. */
$optional = static function (string $key): ?string {
    $value = env($key);

    return ($value === null || $value === '') ? null : (string) $value;
};

return [
    /** URL del front (Next.js), sin barra final. Va en los enlaces de los correos. */
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),

    /** Buzón del equipo (solicitudes de aliados, reclamaciones). */
    'support_email' => (string) env('SUPPORT_EMAIL', 'ayuda@chefconnectmx.com'),
    'whatsapp_number' => $optional('WHATSAPP_NUMBER'),

    /** Versiones vigentes de los textos legales (se guardan al aceptarlos, RF-21). */
    'terms_version' => (string) env('TERMS_VERSION', 'terms-2026-12'),
    'privacy_version' => (string) env('PRIVACY_VERSION', 'privacy-2026-12'),

    /** Ajustes de las reglas de negocio (los valores por defecto viven en `App\Domain\Rules\BusinessRules`). */
    'rules' => [
        'commission_bps' => $optional('COMMISSION_BPS') === null ? null : (int) env('COMMISSION_BPS'),
        'gateway_fee_on_fulfilled' => $optional('GATEWAY_FEE_ON_FULFILLED'),
        /**
         * Recordatorios y check-in del día del evento (F5). Vacío = valor por defecto de `OperationsRules`.
         * `REMINDER_HOURS` = tramos en horas separados por coma (`168,48,24,3`).
         */
        'operations' => [
            'reminderHours' => $optional('REMINDER_HOURS') === null ? null
                : array_values(array_map('intval', array_filter(array_map('trim', explode(',', (string) env('REMINDER_HOURS'))), 'strlen'))),
            'attendanceReminderHours' => $optional('ATTENDANCE_REMINDER_HOURS') === null ? null : (int) env('ATTENDANCE_REMINDER_HOURS'),
            'checkInOpensMinutesBefore' => $optional('CHECK_IN_OPENS_MINUTES_BEFORE') === null ? null : (int) env('CHECK_IN_OPENS_MINUTES_BEFORE'),
            'checkInClosesMinutesAfter' => $optional('CHECK_IN_CLOSES_MINUTES_AFTER') === null ? null : (int) env('CHECK_IN_CLOSES_MINUTES_AFTER'),
            // Horas antes del evento a las que una asistencia sin confirmar entra a la cola del equipo (por defecto 12).
            'attendanceAlertHours' => $optional('ATTENDANCE_ALERT_HOURS') === null ? null : (int) env('ATTENDANCE_ALERT_HOURS'),
        ],
    ],

    'payments' => [
        /** `simulated` (desarrollo) o `mercadopago`. */
        'driver' => (string) env('PAYMENTS_DRIVER', 'simulated'),
        'mercadopago' => [
            'access_token' => $optional('MERCADOPAGO_ACCESS_TOKEN'),
            'webhook_secret' => $optional('MERCADOPAGO_WEBHOOK_SECRET'),
        ],
    ],

    'translation' => [
        'api_key' => $optional('ANTHROPIC_API_KEY'),
        'model' => (string) env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
    ],

    'auth' => [
        'require_email_verification' => filter_var(env('AUTH_REQUIRE_EMAIL_VERIFICATION', false), FILTER_VALIDATE_BOOL),
        'email_link_ttl_minutes' => (int) env('AUTH_EMAIL_LINK_TTL_MINUTES', 60),
    ],

    /** Rutas /api/v1/dev/*: solo en entorno local con la pasarela simulada. */
    'dev_tools' => filter_var(env('DEV_TOOLS', false), FILTER_VALIDATE_BOOL),

    /**
     * Discos de archivos. `ally-media` es público (fotos del perfil, platillos y paquetes); `ally-documents` es privado
     * (INE, comprobante de domicilio, CV…) y solo se abre con la API autenticada del administrador.
     */
    'storage' => [
        'public_disk' => 'ally-media',
        'private_disk' => 'ally-documents',
    ],

    /**
     * Contenido, medios y SEO (CMS). El catálogo de bloques está en `config/cms.php` (lee `shared/cms-blocks.json`).
     *  - `revalidate_secret`: firma HMAC-SHA256 de los avisos de revalidación a `{FRONTEND_URL}/api/revalidate` (sin él no se avisa).
     *  - `internal_api_key`: clave de servicio (`X-Internal-Key`) con la que el front reporta los 404 (sin ella, el endpoint rechaza).
     *  - `preview_secret`: firma de los tokens de vista previa (sin él se deriva de APP_KEY).
     */
    'cms' => [
        'revalidate_secret' => $optional('REVALIDATE_SECRET'),
        'internal_api_key' => $optional('INTERNAL_API_KEY'),
        'preview_secret' => $optional('CMS_PREVIEW_SECRET'),
        'preview_ttl_minutes' => (int) env('CMS_PREVIEW_TTL_MINUTES', 30),
        'max_upload_mb' => (int) env('CMS_MAX_UPLOAD_MB', 10),
        /** Hosts propios además del de FRONTEND_URL (canonical y enlaces internos), separados por coma: `chefconnectmx.com,www.chefconnectmx.com`. */
        'site_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('CMS_SITE_HOSTS', ''))))),
    ],

    /**
     * Dinero y riesgo (F5): reclamaciones con evidencia, contracargos y antifraude de CLABE. Los valores por defecto viven en
     * `App\Domain\Rules\RiskRules`; aquí solo se ajustan (vacío = valor por defecto).
     */
    'risk' => [
        'claim_ally_response_hours' => $optional('CLAIM_ALLY_RESPONSE_HOURS') === null ? null : (int) env('CLAIM_ALLY_RESPONSE_HOURS'),
        'claim_evidence_max_files' => $optional('CLAIM_EVIDENCE_MAX_FILES') === null ? null : (int) env('CLAIM_EVIDENCE_MAX_FILES'),
        'dispute_response_days' => $optional('DISPUTE_RESPONSE_DAYS') === null ? null : (int) env('DISPUTE_RESPONSE_DAYS'),
        'clabe_change_hold_hours' => $optional('CLABE_CHANGE_HOLD_HOURS') === null ? null : (int) env('CLABE_CHANGE_HOLD_HOURS'),
        'clabe_velocity_max_changes' => $optional('CLABE_VELOCITY_MAX_CHANGES') === null ? null : (int) env('CLABE_VELOCITY_MAX_CHANGES'),
    ],

    /**
     * Bandeja de salida de correos (M-07): cada correo se guarda en `email_deliveries` y un trabajo de la cola lo envía con
     * reintentos y espera exponencial (`backoff_seconds` × 2^(intento − 1), con tope de `max_backoff_seconds`).
     */
    'mail' => [
        'max_attempts' => (int) env('MAIL_MAX_ATTEMPTS', 5),
        'backoff_seconds' => (int) env('MAIL_BACKOFF_SECONDS', 60),
        'max_backoff_seconds' => (int) env('MAIL_MAX_BACKOFF_SECONDS', 3600),
    ],
];
