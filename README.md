# ChefConnectMX

Marketplace donde comensales reservan y **pagan por adelantado** a chefs, mixólogos y sommeliers verificados en
Bahía de Banderas (San Pancho, Sayulita, Punta de Mita, Bucerías, Nuevo Nayarit) y Puerto Vallarta.
Este repositorio implementa la **Fase 1 (MVP)** de la especificación del producto y la plataforma de contenido (editor visual,
SEO y paneles) del [plan premium](docs/PLAN-PLATAFORMA-PREMIUM.md).

Son dos aplicaciones:

| Carpeta    | Qué es                                                                                            | Guía                                               |
| ---------- | ------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| `backend/` | **API de Laravel 12 + MySQL/MariaDB**: reglas de negocio, base de datos, pagos, correo, CMS y SEO | [docs/BACKEND-LARAVEL.md](docs/BACKEND-LARAVEL.md) |
| raíz       | **Front en Next.js 16**: sitio público, editor visual, paneles. Solo habla con la API por HTTP    | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)       |

- ✅ Estado por requerimiento (RF-01…RF-21) y siguiente trabajo → [docs/ROADMAP.md](docs/ROADMAP.md)
- 📡 Contrato HTTP → [docs/API.md](docs/API.md), [docs/API-CMS.md](docs/API-CMS.md), [docs/API-PANELS.md](docs/API-PANELS.md)
- 🚀 Despliegue en Plesk → [docs/DEPLOY-PLESK.md](docs/DEPLOY-PLESK.md)
- ✍️ Guía para quien edita contenido → [docs/GUIA-EDITOR.md](docs/GUIA-EDITOR.md) · análisis SEO → [docs/SEO-ANALISIS.md](docs/SEO-ANALISIS.md)
- 📌 Decisiones donde la especificación estaba abierta → [docs/ASSUMPTIONS.md](docs/ASSUMPTIONS.md)
- 🎨 Marca y SEO del sitio actual → [docs/BRAND-AND-SEO.md](docs/BRAND-AND-SEO.md)
- 🤖 Guía para trabajar con Claude Code → [CLAUDE.md](CLAUDE.md)

## Empezar en local

Requisitos: Node.js ≥ 22.12, PHP ≥ 8.2 con Composer y MySQL 8 / MariaDB 10.4+ (XAMPP sirve).

**1. API (Laravel)**, desde `backend/`:

```powershell
composer install
copy .env.example .env      # ajusta DB_* y genera la llave con: php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoDataSeeder
```

Levántala con OPcache (`php artisan serve` funciona, pero en Windows tarda ≈ 1 s por petición), desde la raíz del repositorio:

```powershell
php -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.revalidate_freq=1 -S 127.0.0.1:8000 -t backend/public backend/server-dev.php
```

Y en otra terminal, la cola (correos y avisos de revalidación al front):

```powershell
php backend/artisan queue:work --sleep=1 --tries=3
```

**2. Front (Next.js)**, desde la raíz:

```powershell
npm install
copy .env.example .env.local   # API_URL=http://127.0.0.1:8000 y los secretos compartidos con backend/.env
npm run dev
```

Abre <http://localhost:3000>. Sin `API_URL` el front no arranca: ya no existe un back-end embebido.

En desarrollo la API trae una **pasarela de pago simulada** (`/dev/checkout/<folio>`) y una **bandeja de correos**
(`/dev/outbox`). Las cuentas de demostración (administrador, edición de contenido, comensal y cuatro aliados publicados) comparten
la contraseña de `DemoDataSeeder::DEMO_PASSWORD` en `backend/database/seeders/DemoDataSeeder.php`.

**Recorrido de punta a punta:** entra como comensal → elige un aliado → envía la solicitud → entra como el aliado en
`/es/ally/requests` y acéptala → abre el enlace de pago (`/dev/checkout/<folio>`) y apruébalo → la reserva queda confirmada
y llegan los correos (`/dev/outbox`).

Otros recorridos: **aliado** (`/es/ally`) · **alta de aliado** (`/es/ally/apply`, luego aprobarla en `/es/admin/allies`) ·
**administración** (`/es/admin`) · **contenido** (`/es/admin/cms`, `/es/admin/media`, `/es/admin/seo`, con la cuenta de edición) ·
**landings** (`/es/zones/sayulita`, `/es/occasions/christmas`).

## Comandos

Front (raíz):

```powershell
npm run dev            # servidor de desarrollo (necesita la API)
npm run check          # typecheck + lint + pruebas
npm test               # pruebas (dominio del front, adaptadores HTTP, web)
npm run build          # compilación de producción
npm run e2e            # E2E + axe (Playwright) con API y base propias; Lighthouse: npm run lighthouse (docs/E2E.md)
npm run format         # Prettier
```

API (`backend/`):

```powershell
php artisan test       # pruebas (unitarias + integración contra MySQL real)
composer check         # pint --test + phpstan + phpunit
```

## Configuración y despliegue

El front lee `.env.local` (ver `.env.example`): `API_URL` es obligatoria siempre y, en producción, también `REVALIDATE_SECRET` e
`INTERNAL_API_KEY` (los mismos valores que `backend/.env`). Pagos, correo, almacenamiento y traducción se configuran en la API. El
despliegue completo (API, cola, planificador, front y respaldos) está en [docs/DEPLOY-PLESK.md](docs/DEPLOY-PLESK.md).

## Estructura

```
backend/             API de Laravel (dominio, casos de uso, MySQL, pagos, correo, CMS, SEO)
src/app, web,        front: páginas, Server Actions, Route Handlers y componentes
  components
src/application      contratos del front con la API (casos de uso, puertos y modelos de lectura)
src/infrastructure   adaptadores HTTP de la API y composición (container)
src/domain           tipos y funciones puras que la interfaz necesita (dinero, errores, análisis SEO…)
shared/              catálogo de bloques del editor, compartido por front y API
messages/            traducciones es / en
docs/                arquitectura, API, despliegue, roadmap
```
