@AGENTS.md

# ChefConnectMX — guía para Claude Code

Marketplace donde comensales reservan y **pagan por adelantado** a chefs, mixólogos y sommeliers verificados
("aliados") en Bahía de Banderas y Puerto Vallarta. Este repositorio es la **Fase 1 (MVP)** más la plataforma de contenido
(editor visual, SEO, paneles) del [plan premium](docs/PLAN-PLATAFORMA-PREMIUM.md). La fuente única de verdad del negocio es la
especificación "ChefConnectMX — Especificación MVP (Fase 1) para desarrollo"; los requerimientos se citan como RF-01…RF-21. El
estado de cada uno está en [docs/ROADMAP.md](docs/ROADMAP.md) y las decisiones donde la especificación estaba abierta, en
[docs/ASSUMPTIONS.md](docs/ASSUMPTIONS.md).

## Dos aplicaciones

| Carpeta    | Qué es                                                                                                   | Guía                                               |
| ---------- | -------------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| `backend/` | API de **Laravel 12 + MySQL/MariaDB** (PHP 8.2): dueña de los datos y de **todas** las reglas de negocio | [docs/BACKEND-LARAVEL.md](docs/BACKEND-LARAVEL.md) |
| raíz       | Front en **Next.js 16**: sitio, editor visual, paneles. Solo habla con la API por HTTP desde su servidor | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)       |

Contrato HTTP: [docs/API.md](docs/API.md), [docs/API-CMS.md](docs/API-CMS.md), [docs/API-PANELS.md](docs/API-PANELS.md).
Ya no existe back-end en TypeScript: si una regla de negocio cambia, cambia en Laravel.

## Stack del front

Next.js 16 (App Router, Turbopack) · React 19 · TypeScript 6 estricto · Tailwind CSS 4 · next-intl 4 (es/en) · Puck (editor
visual) · zod 4 · Vitest 5 · Node ≥ 22.12.

> Next.js 16 y next-intl 4 cambiaron APIs respecto a lo que suele recordarse (`middleware` ahora es `proxy`,
> `params` y `searchParams` son promesas…). Lee la guía de `node_modules/next/dist/docs/` antes de escribir código web.

## Comandos

```powershell
npm run dev            # front en :3000 (necesita la API en API_URL)
npm run check          # typecheck + lint + pruebas del front (corre esto antes de dar algo por terminado)
npm run build          # compilación de producción
cd backend; composer check   # pint + phpstan + phpunit de la API (si tocaste backend/)
npm run e2e            # Playwright + axe con su propia API (8001), base chefconnect_test_e2e y front compilado (3100); ≈ 8 min
npm run lighthouse     # presupuestos de rendimiento y accesibilidad (detalle en docs/E2E.md)
```

No corras `next build` mientras corren `npm run e2e` o `npm run lighthouse`: comparten la carpeta `.next`.

Para trabajar en local hacen falta tres procesos (están en `.claude/launch.json` y en el README): la API con OPcache en
`http://127.0.0.1:8000`, la cola de Laravel (`queue:work`) y `npm run dev`. `.env.local` lleva `API_URL`, `REVALIDATE_SECRET` e
`INTERNAL_API_KEY` (los dos últimos iguales a `backend/.env`). En desarrollo la API ofrece pasarela de pago simulada
(`/dev/checkout/<folio>`) y bandeja de correos (`/dev/outbox`). Cuentas de demostración y contraseña:
`backend/database/seeders/DemoDataSeeder.php`. Las pruebas de la API usan MySQL real; si trabajan varios agentes a la vez, cada
uno con su base (`$env:DB_DATABASE='chefconnect_test_x'`).

## Arquitectura del front (regla de dependencia, la impone ESLint)

```
src/domain/          Tipos y funciones puras que la interfaz necesita (Money, Result, ERROR_CODES, análisis SEO).
src/application/     Contratos con la API: casos de uso que invoca la web (use-cases.ts), puertos y modelos de lectura.
src/infrastructure/  Cliente HTTP de la API, adaptadores por área y raíz de composición (container.ts).
src/app, src/web,    Capa web (Next.js). Habla con la aplicación solo a través de `getContainer()`.
src/components
src/config/          Variables de entorno validadas con zod (`API_URL` obligatoria).
shared/              Catálogo de bloques del editor (cms-blocks.json), compartido con la API.
tests/support/       API simulada y utilidades para probar los adaptadores HTTP.
```

Principios que se esperan en cualquier cambio:

- **Dinero**: siempre `Money` (centavos enteros). Nunca flotantes. Los montos **los calcula la API** a partir de los precios
  publicados; el front solo muestra vistas previas y jamás manda una cifra que la API vaya a creer.
- **Fallos esperados** → `Result<T, DomainError>` (con un código de `ERROR_CODES`, el mismo que el enum `ErrorCode` de Laravel).
  Solo se lanza ante bugs o fallos técnicos (`ApiError`). Todo código de error nuevo necesita su mensaje en `messages/es.json` y
  `messages/en.json` (una prueba lo exige).
- **Reglas de negocio** (comisión, plazos, cancelaciones, publicación de perfiles, transiciones de reserva, webhook de pago,
  transacciones y candados) viven en `backend/app/Domain` y `backend/app/Application`. Las configurables llegan al front por
  `GET /meta` (`BusinessRules`): no las repitas como números sueltos.
- **Respuestas de la API**: se validan y se convierten en `src/infrastructure/api/revive.ts`; una respuesta fuera de contrato es
  `ApiError('invalid_response')`, nunca un dato a medias.
- **Seguridad**: toda Server Action y Route Handler verifica sesión y permisos él mismo (`requireUser`), aunque la API también lo
  haga. El token vive en la cookie httpOnly `cc_session`; el navegador nunca habla con la API. Datos sensibles (CURP, RFC, CLABE,
  documentos) solo pasan por el servidor del front (`DownloadProxy`).
- **Idioma**: textos de interfaz solo vía `messages/` (`{es,en}.json` y las áreas `{es,en}/{cms,seo,panel}.json`), nunca literales
  en componentes; comentarios y documentación en español; identificadores en inglés. Contenido público de aliados: un campo por
  idioma (`*_es`, `*_en`).

## Cómo agregar una funcionalidad (rebanada vertical)

1. **API** (`backend/`): dominio y caso de uso con sus pruebas, migración nueva (nunca edites una ya aplicada en producción),
   controlador, petición validada, presentador y ruta. Documenta el endpoint en `docs/API*.md`. `composer check` en verde.
2. **Contrato del front**: tipos de entrada/salida en `src/application/use-cases.ts` (o el puerto/modelo de lectura del área).
3. **Adaptador HTTP** en `src/infrastructure/api/` (con `revive` si trae dinero o fechas) y su prueba contra la API simulada.
4. **Web**: página/acción en `src/app` y `src/web`, textos en ambos idiomas.

## Estado

Los requerimientos RF-01…RF-21 están construidos y probados **en local**, algunos con salvedades: texto legal definitivo, validar
contra Mercado Pago/SMTP/Claude/analítica reales, evidencia en reclamaciones y pruebas E2E. El detalle está en
[docs/ROADMAP.md](docs/ROADMAP.md) y el de la plataforma de contenido, en [docs/PLAN-PLATAFORMA-PREMIUM.md](docs/PLAN-PLATAFORMA-PREMIUM.md).

Convenciones de la capa web que conviene respetar:

- Las Server Actions responden con redirección y un mensaje en la URL (`?ok=clave` / `?error=codigo`); `Flash` solo muestra claves
  de una lista permitida. Los formularios de cliente con `useActionState` son solo los que devuelven errores de campo.
- La marca (dorado `#B28D42`, carbón, Montserrat, logotipo del sitio actual) vive en los tokens de `src/app/globals.css` y en `ui.ts`;
  el texto sobre dorado va en negro (contraste). Fotos: propias o de stock con licencia, registradas en
  `src/components/site/photos.ts` y acreditadas en `public/photos/CREDITS.md`. Detalle en [docs/BRAND-AND-SEO.md](docs/BRAND-AND-SEO.md).
- Todo el diseño por idioma es dinámico (`force-dynamic`): lee la configuración de entorno en cada solicitud. El contenido del CMS
  se cachea con etiquetas que la API invalida al publicar (aviso firmado a `/api/revalidate`).
- Los bloques del editor visual salen del catálogo cerrado `shared/cms-blocks.json`; un bloque nuevo se agrega ahí y en ambos lados
  (componente del front y validación de la API).
- Los perfiles de aliado se publican solo si cumplen la lista de publicación de la API; cualquier cambio que los deje incompletos
  los despublica. Los paquetes con reservas no se reescriben: se archivan y se crea una versión nueva.
