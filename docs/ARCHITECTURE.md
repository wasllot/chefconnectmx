# Arquitectura

ChefConnectMX son dos aplicaciones con un contrato HTTP entre ellas:

```
 Navegador ──► Front (Next.js, raíz del repositorio) ──HTTP──► API (Laravel, backend/) ──► MySQL / MariaDB
   │            páginas, Server Actions, editor visual,          reglas de negocio, pagos,     archivos (storage/)
   │            paneles, metadatos SEO                          correo, CMS, SEO, cola
   └──────────────── fotos públicas (https://api…/storage/…) ◄──┘
```

- **La API es la única dueña de los datos y de las reglas** (dinero, estados de la reserva, plazos, permisos). Su arquitectura
  está en [BACKEND-LARAVEL.md](BACKEND-LARAVEL.md) y su contrato en [API.md](API.md), [API-CMS.md](API-CMS.md) y
  [API-PANELS.md](API-PANELS.md).
- **El front es un _backend for frontend_**: renderiza en el servidor y llama a la API desde ahí con el token de la sesión. El
  navegador nunca habla con la API (salvo para cargar fotos públicas), así que no hay CORS ni token expuesto en JavaScript.

Hasta diciembre de 2026 el front tuvo además un back-end embebido en TypeScript (PostgreSQL/PGlite, Supabase, Mercado Pago, SMTP)
con las mismas reglas. Se portó a Laravel y se retiró para no mantener dos implementaciones; la copia final está en
`.archive/front-antes-del-retiro-back-ts-2026-12-08.zip` (local, fuera de git).

## Capas del front y regla de dependencia

```
        ┌───────────────────────────────────────────────────────────┐
        │  Web (Next.js)   src/app · src/web · src/components       │
        │  páginas, Server Actions, Route Handlers, i18n, editor    │
        └───────────────────────────┬───────────────────────────────┘
                                    │ getContainer()
        ┌───────────────────────────▼───────────────────────────────┐
        │  Infraestructura   src/infrastructure                     │
        │  cliente HTTP de la API · adaptadores · composición       │
        └───────────────────────────┬───────────────────────────────┘
                     implementa     │ contratos
        ┌───────────────────────────▼───────────────────────────────┐
        │  Aplicación   src/application                             │
        │  casos de uso que invoca la web · puertos · lectura       │
        └───────────────────────────┬───────────────────────────────┘
                                    │ usa
        ┌───────────────────────────▼───────────────────────────────┐
        │  Dominio   src/domain   (TypeScript puro)                 │
        │  Money · Result y códigos de error · tipos · análisis SEO │
        └───────────────────────────────────────────────────────────┘
```

Las dependencias solo apuntan hacia adentro y **lo verifica ESLint** (`eslint.config.mjs`, `no-restricted-imports`): el dominio
no importa aplicación, infraestructura ni frameworks; la aplicación no importa adaptadores; la web solo llega a la
infraestructura por `getContainer()`.

- **Dominio** (`src/domain`): lo puro que la interfaz necesita para mostrar y validar sin preguntarle a la API: `Money` (centavos
  enteros), `Result` y `ERROR_CODES`, tipos nominales, reglas configurables que se muestran (`BusinessRules`, que llegan de
  `GET /meta`) y el motor de análisis SEO y de legibilidad del editor (`src/domain/seo`). **Ninguna regla de negocio se decide aquí**:
  la API vuelve a validar todo.
- **Aplicación** (`src/application`): los contratos que la web consume. `use-cases.ts` define `WebUseCases` (entrada y salida de
  cada operación), `ports/` los puertos (identidad, CMS, SEO, descargas, herramientas de desarrollo) y `read-models/` las formas de
  lectura (catálogo, reserva, administración, paneles, CMS, SEO).
- **Infraestructura** (`src/infrastructure/api`): `ApiClient` (`/api/v1`, token `Bearer`, tiempo límite, errores tipados),
  un adaptador por área (`api-use-cases.ts`, lectores, `cms/`, `seo/`, `panels/`), `revive.ts` (convierte el JSON en `Money` y
  fechas, y rechaza respuestas fuera de contrato) y `api-container.ts`, que arma todo con las reglas vigentes de `GET /meta`.
- **Web**: páginas y Server Actions. Toda acción vuelve a verificar la sesión y el rol (`requireUser`) aunque la API también lo haga.

### Sesión

El inicio de sesión llama a la API y guarda el token de Sanctum en la cookie httpOnly `cc_session`; cada llamada del servidor lo
reenvía como `Authorization: Bearer`. `homeForRole` decide a dónde llega cada rol (comensal, aliado, administración, edición).
Como todas las llamadas salen del servidor del front, cada una lleva también la IP del visitante (`X-Client-Ip`, firmada con
`INTERNAL_API_KEY`); la API solo la acepta con la clave válida (`UseForwardedClientIp`) y así sus límites de uso cuentan por
visitante y no por servidor.

## Contenido, caché y SEO

- **Editor visual** (Puck, `/admin/cms`): catálogo cerrado de bloques en `shared/cms-blocks.json`, compartido con la API, que valida
  cada página al guardarla. Las páginas publicadas se leen con `unstable_cache` y etiquetas; la vista previa usa Draft Mode.
- **Revalidación**: al publicar, la API encola un aviso firmado con HMAC (`REVALIDATE_SECRET`, firmado al enviarse) a
  `/api/revalidate`, que invalida las etiquetas y rutas afectadas.
- **SEO**: `seo/resolve` de la API entrega título, descripción, canónica, robots, `hreflang`, Open Graph y datos estructurados de
  cada ruta (`seoMetadata`, `SeoJsonLd`). `proxy.ts` aplica el enrutamiento de idioma y las **redirecciones** del panel SEO desde
  una copia en memoria (ETag, renovación cada 45 s); los 404 se reportan a la API con `INTERNAL_API_KEY` (cabecera
  `X-Internal-Key`) para el monitor.
- **Medios**: la biblioteca vive en la API; las fotos públicas se sirven desde su `storage` (`mediaBaseUrl` de `GET /meta`).

## Dinero y reservas

Todas las garantías viven en la API (detalle en [BACKEND-LARAVEL.md](BACKEND-LARAVEL.md)):

1. **Centavos enteros** (`Money`) en ambos lados; el front rechaza un monto no entero en una respuesta.
2. **El servidor decide los montos**: la API cotiza con los escalones publicados; el formulario solo muestra una vista previa.
3. **Transacciones con candado de fila** sobre la reserva y el aliado, para que dos aceptaciones simultáneas no aparten la misma fecha.
4. **Webhook de pago** (lo recibe la API, no el front): firma → consulta del pago a la pasarela → idempotencia por evento →
   comparación contra el total del servidor → **anomalías registradas, nunca descartadas**.
5. **Reembolsos idempotentes** y la identidad contable de una cancelación:
   `reembolso + pago al aliado + comisión de ChefConnectMX = total − comisión de la pasarela`.

### Flujo de una reserva

```
Comensal                    ChefConnectMX (API)                    Aliado             Mercado Pago
   │  solicitud (sin pago)       │                                    │                    │
   ├────────────────────────────►│ valida, cotiza, guarda "requested" │                    │
   │                             ├───────── aviso ───────────────────►│                    │
   │                             │◄── acepta (≤24 h; 6 h si <72 h) ───┤                    │
   │                             │ crea enlace de pago ───────────────┼───────────────────►│
   │                             │ guarda "accepted" (fecha apartada) │                    │
   │◄──── enlace de pago ────────┤                                    │                    │
   ├─────────────── paga (≤24 h; 6 h si <72 h) ───────────────────────┼───────────────────►│
   │                             │◄──────────── webhook firmado ──────┼────────────────────┤
   │                             │ verifica, aplica una vez, "confirmed"                   │
   │◄──── confirmación ──────────┤──────────── confirmación ─────────►│                    │
   │                             │ (planificador) servicio terminado → "completed" → liquidación 48 h
```

Estados: `requested → accepted → confirmed → completed → settled`; `requested → rejected | expired`;
`accepted → expired`; `confirmed → cancelled → refunded`. El planificador de Laravel cierra solicitudes sin respuesta y
aceptaciones sin pago, y libera la fecha.

## Pruebas

- **Front** (`npm test`, Vitest): dominio puro (dinero, análisis SEO), adaptadores HTTP contra una API simulada
  (`tests/support/fake-api.ts`: contrato de cada endpoint, errores, montos fuera de contrato), utilidades de la web y paridad de
  traducciones es/en (todo código de error tiene mensaje).
- **API** (`php artisan test`): unitarias del dominio y de los casos de uso, e integración contra **MySQL real** (candados,
  concurrencia, webhook, cancelaciones, CMS, SEO). `tests/Unit/ArchitectureTest.php` hace cumplir las capas de Laravel.
- **Punta a punta** (`npm run e2e`, Playwright + axe) sobre el front compilado y una API con base propia, y **Lighthouse** con
  presupuestos (`npm run lighthouse`): ver [E2E.md](E2E.md).

## Decisiones técnicas (ADR resumido)

1. **Laravel + MySQL** para la API, porque el servidor de producción es Plesk; Next.js se queda como front.
2. **El front no toca la base de datos**: solo HTTP con un contrato versionado (`/api/v1`). Una sola implementación de las reglas.
3. **`proxy.ts`** (antes `middleware`) combina el enrutamiento de idioma de next-intl y las redirecciones del panel SEO.
4. **Idioma siempre en la URL** (`/es`, `/en`), con `hreflang` y canónica; el segmento del tipo de aliado se traduce
   (`/es/mixologo/…`, `/en/mixologist/…`) y redirige al canónico.
5. **Contenido editable con un catálogo cerrado de bloques**: el equipo arma páginas sin romper la marca; las páginas clave
   (inicio, confianza) caen a su versión en código si no hay una publicada.
6. **Correos de mejor esfuerzo**, encolados en la API: un correo caído nunca revierte un cambio de estado.
7. **Sin CSP estricta** todavía (Next necesita nonces para scripts en línea); sí hay cabeceras de seguridad básicas.
8. **Páginas por solicitud** (`force-dynamic`, el diseño lee la configuración de entorno) con **caché de datos** donde pesa:
   páginas del CMS con `unstable_cache` y etiquetas que la API invalida al publicar.
9. **Analítica con consentimiento previo**: GA4, Meta Pixel y Google Ads no se cargan hasta que el visitante acepta; los eventos
   viven en `src/lib/analytics.ts`.
10. **Archivos en la API**: fotos públicas en su `storage`; documentos del alta en un disco privado que el front solo reenvía a
    quien tiene permiso (`DownloadProxy`).
