# 03 — Builder visual, SEO, paneles y animación: tecnología y reutilización de código abierto

Fecha de los datos: **7 de diciembre de 2026**. Alcance: investigación y propuesta. No se modificó código del proyecto ni se instaló nada
en él (las pruebas se hicieron en carpetas temporales fuera del repositorio).

## 0. Cómo leer este documento

Cada dato lleva su grado de certeza. Donde no lo lleva, es una decisión de diseño mía.

| Marca    | Significado                                                                                                                                                                               |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **[V]**  | Verificado hoy con una herramienta: `npm view`, API de Packagist, API de GitHub, `composer require --dry-run`, medición propia, lectura del código/README del paquete o prueba ejecutada. |
| **[D]**  | Leído hoy en documentación oficial (se cita la URL en la sección 9).                                                                                                                      |
| **[E]**  | Estimación o juicio del arquitecto. No es un dato medido.                                                                                                                                 |
| **[NV]** | No pude verificarlo. La lista completa está en la sección 8.                                                                                                                              |

Cómo se verificó:

- **npm**: `npm view <paquete> version license time.modified dist.unpackedSize peerDependencies` contra `registry.npmjs.org` (83 paquetes).
- **Composer**: API de Packagist (`packages/<v>/<p>.json` y `p2/`) y, sobre todo, **`composer require <paquete> --dry-run` en un proyecto
  de prueba aislado con `php 8.2.12` y `laravel/framework ^12`** (resolvió Laravel v12.75.0). Es la prueba real de compatibilidad con el stack del back-end.
- **GitHub**: API sin autenticar (`stargazers_count`, `open_issues_count` —incluye PR—, `pushed_at`, licencia). Estrellas e issues son del 2026-12-07.
- **Fechas de "última publicación"**: salvo que se indique la fecha de una versión concreta, son `time.modified` del registro (la última vez que se tocó el paquete, que puede deberse a una canaria o a una etiqueta). La fecha de la versión estable puede ser unos días anterior (ejemplo: Puck 0.24.2 se publicó el 2026-11-23 y el paquete se modificó el 2026-12-03).
- **Tamaños de bundle**: medidos con esbuild (minificado, `target es2022`, gzip) en una carpeta temporal. Son comparables entre sí, no son los números de Turbopack.
- **Next.js 16.5.0**: documentación incluida en `node_modules/next/dist/docs/` (conforme a `AGENTS.md`) y una **prueba de enrutamiento ejecutada** con `next build` + `next start` (sección 6.2).

---

## 1. Resumen ejecutivo

### 1.1 Decisiones recomendadas

| Requisito                                            | Tecnología elegida                                                                                                                                                                                            | Versión verificada                                                                                   | Licencia     | Por qué                                                                                                                                                                                             | Riesgo principal                                                                                                                                  |
| ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| **A. Builder visual de páginas**                     | **Puck** (`@puckeditor/core`) embebido en el front Next, con `Render` en RSC                                                                                                                                  | 0.24.2 (publicada 2026-11-23; el paquete se modificó por última vez el 2026-12-03, por canarias) [V] | MIT [V]      | Renderiza con **nuestros** componentes React y tokens; guarda un JSON que nosotros enviamos a MySQL vía Laravel; HTML real en servidor; sin SaaS; 13.8 k estrellas y release cada pocas semanas [V] | Es **0.x** (puede romper entre minors). No trae estilos por breakpoint, versiones/borradores ni biblioteca de medios: se construyen (sección 2.6) |
| A. Persistencia, borradores, versiones, programación | Tablas propias `pages`, `page_versions`, `site_globals`… en MySQL, API Laravel                                                                                                                                | n/a                                                                                                  | propio       | Puck solo da el editor; versiones y publicación en Puck son del servicio de pago Puck Cloud [D]                                                                                                     | Trabajo propio (estimado en 6.11)                                                                                                                 |
| **B. Módulo SEO tipo Yoast**                         | Módulo propio: motor de análisis en TypeScript puro + panel en el editor + tablas `seo_*`                                                                                                                     | `stopword` 3.1.5 (lista `spa`) [V]                                                                   | MIT [V]      | `yoastseo` 3.7.0 es **GPL-3.0** [V]: no se incrusta en un producto comercial cerrado (3.3)                                                                                                          | Calidad lingüística en español: se mitiga con pruebas y con la escala INFLESZ                                                                     |
| B. Metadatos, sitemap, robots, hreflang              | API nativa de Next 16 (`generateMetadata`, `sitemap.ts`, `robots.ts`), ya en uso                                                                                                                              | next 16.5.1 [V]                                                                                      | MIT          | `next-seo` y `next-sitemap` no hacen falta; `next-sitemap` 4.2.3 no se actualiza desde 2023-09 [V]                                                                                                  | Los metadatos se transmiten en streaming salvo para bots limitados (documentado) [D]                                                              |
| B. JSON-LD                                           | Tipos `schema-dts` + el helper `jsonLd()` que ya existe                                                                                                                                                       | 2.1.0 [V]                                                                                            | Apache-2.0   | Tipado sin dependencia de ejecución; el helper ya escapa `<`                                                                                                                                        | **Google dejó de mostrar el rich result de FAQ el 2026-05-07** [D]: el FAQPage ya no rinde en Google                                              |
| B. Redirecciones 301                                 | Tabla `redirects` + instantánea en `proxy.ts` (Node, por defecto en Next 16)                                                                                                                                  | Next 16.5 [D]                                                                                        | propio       | `next.config` redirects no es editable sin redeploy; `spatie/laravel-missing-page-redirector` actúa en rutas de Laravel, y la API no sirve páginas [E]                                              | `proxy.ts` no debe depender de estado compartido [D]: hay que degradar con gracia                                                                 |
| **C. UI de paneles**                                 | **shadcn/ui** (CLI 4.24.1) sobre `radix-ui` 1.8.3 + Tailwind 4.3.5; se queda en Next                                                                                                                          | shadcn 4.24.1, radix-ui 1.8.3 [V]                                                                    | MIT          | Marca coherente, reglas de negocio en los casos de uso, un solo despliegue; shadcn está actualizado para React 19 y Tailwind v4 [D]                                                                 | Es copiar código a nuestro repo: lo mantenemos nosotros                                                                                           |
| C. Tablas / filtros                                  | TanStack Table + nuqs (filtros en la URL)                                                                                                                                                                     | 9.3.1 / 2.10.3 [V]                                                                                   | MIT          | v9 ya es `latest` estable [V]                                                                                                                                                                       | v9 es reciente; los endpoints admin actuales **no paginan** (sección 4.4)                                                                         |
| C. Gráficas                                          | Recharts (con los componentes `chart` de shadcn)                                                                                                                                                              | 3.11.3 [V]                                                                                           | MIT          | Compatible con React 19 [V]; `@tremor/react` 3.18.7 solo declara React 18 y no se publica desde 2025-01 [V]                                                                                         | —                                                                                                                                                 |
| C. Calendario / agenda                               | FullCalendar 7 (`fullcalendar` + `@fullcalendar/react` + `temporal-polyfill`); alterna: Schedule-X                                                                                                            | 7.1.5 / 4.9.2 [V]                                                                                    | MIT [V]      | Vistas semana/día/mes y selección por arrastre para disponibilidad                                                                                                                                  | v7 es una reescritura (paquete único, requiere `temporal-polyfill`); vistas Timeline son de pago [D]                                              |
| C. Formularios                                       | react-hook-form + `@hookform/resolvers` + zod (ya en uso)                                                                                                                                                     | 7.93.0 / 7.0.12 / 4.6.7 [V]                                                                          | MIT          | zod 4 es compatible con los resolvers 7 [V]                                                                                                                                                         | —                                                                                                                                                 |
| C. Orden por arrastre, menús                         | `@dnd-kit/react`                                                                                                                                                                                              | 0.5.3 [V]                                                                                            | MIT          | Es la línea mantenida de dnd-kit (Puck usa la misma familia) [V]                                                                                                                                    | Pre-1.0; el `core`/`sortable` clásicos quedaron en 2024-12 [V]                                                                                    |
| C. Texto enriquecido en paneles                      | Tiptap                                                                                                                                                                                                        | 3.35.2 [V]                                                                                           | MIT (núcleo) | Puck ya lo trae internamente [V]; núcleo gratuito [D]                                                                                                                                               | Lo de pago es Cloud/colaboración, que no necesitamos [D]                                                                                          |
| C. Subida de archivos                                | `react-dropzone` + endpoint propio                                                                                                                                                                            | 20.2.1 [V]                                                                                           | MIT          | Uppy 6 no aporta nada que justifique su peso aquí [E]                                                                                                                                               | —                                                                                                                                                 |
| C. Panel de admin alterno en Laravel                 | **No usar Filament / Nova / Orchid**                                                                                                                                                                          | Filament 5.12.5 / 4.17.5 resuelven con PHP 8.2 + Laravel 12 [V]                                      | MIT          | La tabla de Filament lee filas con **Eloquent** [D] y nuestra arquitectura prohíbe Eloquent para el negocio; marca y casos de uso se duplicarían                                                    | Menos "panel gratis"; más trabajo en Next                                                                                                         |
| **D. Animación**                                     | **CSS** (scroll-driven animations, `@starting-style`) + **View Transitions** de React 19.3 + `motion` solo vía API _mini_ / `LazyMotion` donde haga falta; **sin GSAP**; Lenis opcional y apagado por defecto | motion 15.0.1, lenis 1.3.30 [V]                                                                      | MIT          | Medido: `animate` mini = 3.3 kB gzip; `LazyMotion` + `domAnimation` = unos 36 kB netos; GSAP + ScrollTrigger = 45.6 kB (secciones 5.1–5.3)                                                          | GSAP tiene licencia propia con una cláusula contra herramientas visuales competidoras de Webflow [D]: peligrosa justo en un proyecto con builder  |

### 1.2 Hallazgos que cambian el plan

1. **PHP 8.2 sale de soporte de seguridad el 2026-12-31** (en 24 días) [D]. Laravel 12 recibe parches de seguridad hasta 2027-02-24 y ya existe Laravel 13 (`php ^8.3`) [D][V].
   Con PHP 8.2 **no se pueden instalar las últimas versiones** de varios paquetes de Spatie: sitemap 8.2.0, activitylog 5.1.7, translatable 6.15.0,
   query-builder 7.3.10, schema-org 5.0.2, responsecache 8.7.0, image 3.9.10 y backup 10.5.1 exigen `php ^8.4`; permission 8.6.0 exige `^8.3` [V]. Filament Fabricator 4.x exige `^8.3` [V].
   Recomiendo **subir el sitio de la API a PHP 8.4** en Plesk antes de abrir al público (decisión de infraestructura, fuera del alcance de esta investigación).
   Mientras tanto, la sección 7 lista solo versiones que resuelven con PHP 8.2.
2. **Puck es 0.x.** Fijar la versión exacta (`0.24.2`, sin `^`) y actualizar con un procedimiento (lectura del CHANGELOG, pruebas de contrato del JSON). Hay migración de datos entre minors en el historial [V].
3. **El enrutamiento tiene un conflicto real y probado**: con `[locale]/[type]/[slug]` ya existente, una página del builder de **dos segmentos** (`/es/nosotros/equipo`) cae en la ruta de aliados y no en un `[...path]` (probado, 6.2). Solución propuesta: rutas de un segmento + capturador `[...path]` + fallback dentro de `[type]/[slug]`.
4. **El layout `[locale]/layout.tsx` declara `dynamic = 'force-dynamic'`**, lo que fuerza `cache: 'no-store'` en todos los `fetch` del árbol [D][V]: con eso no hay ISR ni revalidación por etiqueta. Hay que quitarlo del layout (6.6).
5. **Tailwind no ve clases que vienen de la base de datos.** Un builder tipo Elementor con estilos libres no encaja con Tailwind compilado en build: los controles de estilo del builder deben mapear a un conjunto **finito** de variantes o a variables CSS (6.9).
6. **`yoastseo` es GPL-3.0**: no se incrusta. Un código GPL servido al navegador del administrador es, con alta probabilidad, "conveying" y obliga a licenciar el conjunto bajo GPL (3.3). Se reimplementa el análisis con umbrales documentados.
7. **Google dejó de mostrar el rich result de FAQ el 2026-05-07** [D] y las reseñas con estrellas no aplican a `Service`/`Person` (tipos no listados como elegibles) [D]. El módulo SEO debe tratar el schema como ayuda de comprensión, no como promesa de estrellas.
8. **Las listas del panel admin actual devuelven arreglos completos** (`GET /admin/allies`, `/admin/bookings?limit=`) [D, API.md]. Tablas con filtros reales piden paginación, orden y búsqueda en servidor (4.4).
9. **Un editor con token puede saltarse el BFF**: el token vive en una cookie httpOnly del dominio del front, pero el propio usuario puede extraerlo y llamar a la API directamente. La validación del JSON del builder tiene que estar **también en Laravel** (6.8).

### 1.3 Decisiones que necesito del equipo o del cliente

- Versión de PHP del sitio de la API (8.3/8.4 recomendado) y fecha para pasar a Laravel 13.
- ¿El front se publicará en el dominio raíz (`chefconnectmx.com`) o en `app.`? Cambia la estrategia de redirecciones 301 desde WordPress (ver `docs/BRAND-AND-SEO.md`).
- Rol nuevo `editor` (contenido y SEO, sin acceso a dinero): propuesto en 6.8.
- Nivel de libertad del builder: solo bloques con variantes (recomendado) o estilos libres (no recomendado, 6.9).

---

## 2. Parte A — Builder visual de páginas

### 2.1 Criterios

"Tipo Elementor" se traduce en los siguientes criterios. Los dos marcados con (*) son eliminatorios para este proyecto.

1. Arrastrar y soltar, con edición en contexto (se ve la página real mientras se edita).
2. Vista responsive escritorio / tableta / móvil.
3. Plantillas y bloques reutilizables.
4. Deshacer y rehacer.
5. Biblioteca de medios.
6. Permisos por rol.
7. Borradores, publicar, versiones, programar.
8. (*) Renderiza con **nuestros componentes React y tokens de marca**, no HTML genérico.
9. Contenido bilingüe es/en.
10. (*) JSON guardado en **nuestra base MySQL vía la API Laravel**, sin depender de un SaaS.
11. SSR/SEO: HTML real con Next, no solo JavaScript de cliente.
12. Licencia y costo compatibles con un producto comercial cerrado.
13. Mantenimiento, comunidad, accesibilidad del contenido generado.

### 2.2 Datos verificados por candidato

Estrellas, issues (incluyen PR abiertos) y último `push` de la API de GitHub; versión, licencia y fecha de npm/Packagist. Todo [V] salvo que se indique.

| Candidato                        | Paquete / versión                                                                   | Licencia                                                      | Última publicación                                                | Estrellas           | Issues+PR abiertos | Compatibilidad                                                                               |
| -------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------------------- | ----------------------------------------------------------------- | ------------------- | ------------------ | -------------------------------------------------------------------------------------------- |
| **Puck**                         | `@puckeditor/core` 0.24.2 (el antiguo `@measured/puck` quedó en 0.20.2, 2026-01-29) | MIT                                                           | 2026-11-23 (0.24.2)                                               | 13 822              | 200                | peer `react ^18 \|\| ^19`; export `react-server` → `rsc`                                     |
| **GrapesJS**                     | `grapesjs` 0.23.9; `@grapesjs/react` 2.0.0                                          | BSD-3-Clause; MIT                                             | 2026-11-03; 2026-03-06 (repo del wrapper: último push 2025-02-20) | 26 500; 184         | 25; 12             | wrapper `react ^18 \|\| ^19`; 12 MB desempaquetado                                           |
| **Craft.js**                     | `@craftjs/core` 0.2.12                                                              | MIT                                                           | **2025-02-14**                                                    | 8 769               | 226                | peer incluye React 19, pero sin cambios en 22 meses                                          |
| **Builder.io**                   | `@builder.io/sdk-react` 5.4.10; `sdk-react-nextjs` 0.26.10                          | campo `license` vacío en npm; repo MIT                        | 2026-12-02                                                        | 8 892               | 188                | Next ≥ 13.5.9, React ≥ 18.2                                                                  |
| **Plasmic**                      | `@plasmicapp/loader-nextjs` 2.0.36                                                  | MIT (repo y paquetes)                                         | 2026-12-07                                                        | 7 192               | 45                 | Next ≥ 14, React ≥ 18.2                                                                      |
| **Webstudio**                    | `webstudio` 0.316.0                                                                 | **AGPL-3.0-or-later** (y un paquete de animación propietario) | 2026-12-07                                                        | 9 219               | 337                | n/a                                                                                          |
| **Payload CMS**                  | `payload` 3.94.2; `@payloadcms/next` 3.94.2                                         | MIT                                                           | 2026-12-06                                                        | 46 169              | 1 827              | `next >=16.4.5 <17`, React 19; bases: **MongoDB, Postgres, SQLite** (sin MySQL)              |
| **TinaCMS**                      | `tinacms` 3.15.2                                                                    | Apache-2.0                                                    | 2026-11-25                                                        | 13 903              | 489                | contenido en Git (Markdown/MDX/JSON) con GraphQL                                             |
| **Storyblok** (SaaS, referencia) | `@storyblok/react` 8.1.1                                                            | MIT (SDK)                                                     | 2026-12-07                                                        | 71 (monorepo nuevo) | 35                 | React 18/19                                                                                  |
| **Sanity** (SaaS, referencia)    | `sanity` 6.27.0; `next-sanity` 13.5.2                                               | MIT                                                           | 2026-12-07                                                        | 6 415               | 349                | `next ^16`, `react ^19.2.3`                                                                  |
| **Filament Fabricator**          | `z3d0x/filament-fabricator` v4.1.0 (3.x para Filament 4)                            | MIT                                                           | 2026-05-06                                                        | 387                 | 2                  | 4.x pide Filament ^5 y **PHP ^8.3** (no instala con 8.2); 3.x: Filament ^4, PHP ^8.2         |
| **Statamic**                     | `statamic/cms` v6.44.2                                                              | **propietaria** (Packagist)                                   | 2026-12-02                                                        | 4 923               | 214                | Laravel ^12 o ^13; resuelve con PHP 8.2                                                      |
| **Twill**                        | `area17/twill` 3.6.0                                                                | Apache-2.0                                                    | 2026-07-19                                                        | 3 969               | 135                | Laravel 9–13; resuelve con PHP 8.2                                                           |
| **Winter CMS**                   | `wintercms/winter` v1.2.15                                                          | MIT                                                           | 2026-11-04                                                        | 1 522               | 141                | la última versión estable requiere `laravel/framework ^9.1`: **incompatible con Laravel 12** |
| **October CMS**                  | `october/october` v4.4.15                                                           | **propietaria**                                               | 2026-11-30                                                        | 11 151              | 9                  | Laravel ^12                                                                                  |

### 2.3 Matriz de criterios

"Sí / Parcial / No" según lo verificado. Los criterios 8 y 10 son eliminatorios.

| Criterio                                           | Puck                                                                                                                  | GrapesJS                                                                                      | Craft.js                | Builder.io                                                         | Plasmic                                                             | Webstudio                                   | Payload                                                                  | Tina                                | Storyblok/Sanity                                                                       | Fabricator/Twill/Statamic                   |
| -------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- | ----------------------- | ------------------------------------------------------------------ | ------------------------------------------------------------------- | ------------------------------------------- | ------------------------------------------------------------------------ | ----------------------------------- | -------------------------------------------------------------------------------------- | ------------------------------------------- |
| 1 DnD + edición en contexto                        | Sí [D]                                                                                                                | Sí                                                                                            | Parcial (sin UI propia) | Sí                                                                 | Sí                                                                  | Sí                                          | Parcial (formulario + Live Preview; no se arrastra sobre la página) [D]  | Parcial (contenido, no maquetación) | Sí (Storyblok: editor visual en todos los planes [D]) / Sí (Sanity: click-to-edit [D]) | No (formularios de bloques)                 |
| 2 Vista responsive                                 | Sí, `viewports` 360/768/1280/ancho completo [D]                                                                       | Sí                                                                                            | No (a construir)        | Sí                                                                 | Sí                                                                  | Sí                                          | Sí (breakpoints del Live Preview) [D]                                    | Parcial                             | Sí                                                                                     | No                                          |
| 3 Plantillas / bloques reutilizables               | No (propio)                                                                                                           | Parcial                                                                                       | No                      | Sí                                                                 | Sí                                                                  | Sí                                          | Parcial (bloques)                                                        | No                                  | Sí                                                                                     | Parcial                                     |
| 4 Deshacer / rehacer                               | Sí (tipo `History` + atajos) [V]                                                                                      | Sí [E]                                                                                        | Sí [E]                  | Sí                                                                 | Sí                                                                  | Sí                                          | Parcial                                                                  | n/a                                 | Sí                                                                                     | n/a                                         |
| 5 Biblioteca de medios                             | No (campo `external`/propio) [D]                                                                                      | Sí (Asset Manager)                                                                            | No                      | Sí                                                                 | Sí                                                                  | Sí                                          | Sí                                                                       | Sí                                  | Sí                                                                                     | Sí                                          |
| 6 Permisos por rol                                 | Parcial: banderas `drag/duplicate/delete/edit/insert` en el editor [V]; el rol se mapea y se hace cumplir en servidor | No                                                                                            | Parcial                 | Sí (de pago)                                                       | Sí                                                                  | Parcial                                     | Sí                                                                       | Parcial                             | Sí                                                                                     | Parcial                                     |
| 7 Borradores / versiones / programar               | **No en el código abierto**: solo en el servicio de pago Puck Cloud [D]                                               | No                                                                                            | No                      | Sí                                                                 | Sí                                                                  | Parcial                                     | Sí: `versions.drafts`, `autosave`, `schedulePublish` (requiere Jobs) [D] | vía Git                             | Sí                                                                                     | Parcial                                     |
| **8 Nuestros componentes React y tokens**          | **Sí**: `Config` con tus componentes y `Render` [D][V]                                                                | **No**: produce HTML/CSS; el proyecto recomienda no tratar HTML como capa de persistencia [D] | Sí                      | Sí (registro de componentes)                                       | Sí (registro)                                                       | No (su propio sistema de componentes)       | Sí                                                                       | Parcial                             | Sí                                                                                     | No (Blade)                                  |
| 9 Bilingüe es/en                                   | Parcial: un árbol por idioma; diccionario del editor a medida (sin español incluido) [D]                              | No nativo                                                                                     | No                      | Sí                                                                 | Parcial                                                             | Parcial                                     | Sí (localización)                                                        | Parcial                             | Sí                                                                                     | Parcial                                     |
| **10 JSON en nuestro MySQL vía Laravel, sin SaaS** | **Sí**: `Data = { root, content, zones }` es JSON plano que guardamos donde queramos [V]                              | Sí: almacenamiento remoto con `urlLoad`/`urlStore` [D]                                        | Sí                      | **No**: contenido en la nube de Builder                            | **No** (su propia BD; autoalojar es posible pero con otra base) [D] | No (Postgres propio)                        | **No**: sin adaptador MySQL; segundo backend con otra base [D][V]        | No (Git)                            | **No** (SaaS)                                                                          | Sí en Laravel, pero **sin Next** como front |
| 11 SSR / HTML real en Next                         | Sí: `Render` en RSC [D]                                                                                               | Parcial (HTML/CSS inyectado)                                                                  | Parcial                 | Sí                                                                 | Sí                                                                  | n/a                                         | Sí                                                                       | Sí                                  | Sí                                                                                     | n/a                                         |
| 12 Licencia / costo                                | MIT                                                                                                                   | BSD-3                                                                                         | MIT                     | SaaS de pago (los precios publicados discrepan entre fuentes) [NV] | MIT + hosting de pago                                               | AGPL: **incompatible** con producto cerrado | MIT                                                                      | Apache-2.0                          | SaaS: Storyblok gratis (1 puesto) o 99 USD/mes [D]                                     | Statamic Pro 349 USD por sitio [D]          |
| 13 Mantenimiento                                   | Alto, **0.x**                                                                                                         | Alto (25 issues abiertos en 26 k estrellas)                                                   | **Estancado**           | Alto                                                               | Alto                                                                | Alto                                        | Muy alto                                                                 | Alto                                | Alto                                                                                   | Alto                                        |

### 2.4 Notas por candidato

- **Puck**: es el único con la combinación 8 + 10 + 11 resuelta sin SaaS. Datos reales del paquete: tipos `ComponentConfig`, `Config`, `Data`, `Permissions`, `Plugin`, `Viewports`, `History` [V]; dependencias propias `@dnd-kit/*` 0.4.0, Tiptap 3.30, zustand, `happy-dom` [V]; plugin oficial `@puckeditor/plugin-heading-analyzer` (útil para el SEO) [V]. CHANGELOG reciente: 0.24.0 (2026-10-29) añade campos de casilla, pestañas y grupos de campos y `InlineTextField`; 0.23.0 (2026-08-07) añade el diccionario de textos del editor [V]. El editor pesa **1.05 MB minificado / 320 kB gzip** repartidos en 19 _chunks_ (esbuild, React externo): solo se carga en el panel [V].
- **GrapesJS**: muy maduro y con mejor control de estilos libres que Puck, pero su modelo es **HTML + CSS**, no componentes React; para igualar el diseño tendríamos que reimplementar cada bloque como componente GrapesJS y servir HTML inyectado: se pierde la hidratación de nuestros componentes (tarjetas de aliados, formularios de reserva) y los tokens. Descartado por el criterio 8.
- **Craft.js**: bueno como biblioteca, pero sin interfaz (habría que construir todo el editor) y sin actividad desde 2025-02-14 [V]. Descartado por mantenimiento.
- **Builder.io y Plasmic**: los dos mejores editores visuales del grupo, y los dos con el contenido fuera de nuestro MySQL (criterio 10). Plasmic permite autoalojar su plataforma (foro oficial y repo MIT), pero con su propia base y sin Laravel; además el conteo de vistas aplica al usar el _loader_ [D]. No resuelven el requisito "JSON en nuestra base".
- **Webstudio**: AGPL-3.0-or-later [V]. Si lo modificáramos y lo ofrecemos por red, hay que liberar el código; incompatible con un producto comercial cerrado. Además tiene su propio sistema de componentes.
- **Payload**: excelente CMS, pero exige MongoDB, Postgres o SQLite [D][V] (no existe `@payloadcms/db-mysql`: 404 en npm). Habría un segundo backend con otra base, duplicando usuarios, medios y reglas; y se instalaría dentro de la app de Next, lo que mezcla el despliegue. Su Live Preview es un iframe que se actualiza mientras se edita un formulario, no un lienzo arrastrable [D]. Es la mejor alternativa si algún día se abandona Laravel.
- **TinaCMS**: contenido en Git; exige un flujo de Git que el cliente no tiene en Plesk. Descartado.
- **Storyblok / Sanity**: referencia de UX de edición en contexto. SaaS: el contenido vive en su nube.
- **Laravel (Fabricator, Statamic, Twill, Winter/October)**: editan formularios de bloques y renderizan con **Blade**, no con React ni con nuestros tokens; romperían la decisión de un solo front en Next. Statamic y October son de licencia propietaria; Winter requiere Laravel 9; Fabricator 4.x requiere PHP 8.3.

### 2.5 Recomendación única: Puck

**Puck embebido en el front, JSON en MySQL vía la API Laravel.** Justificación en una línea por criterio eliminatorio: nuestros componentes (8) porque el editor se configura con un `Config` de componentes React nuestros; nuestro MySQL (10) porque el resultado es un JSON plano que persistimos nosotros; HTML real (11) porque `Render` corre en Server Components [D].

Lo que Puck da hoy, verificado: lienzo con iframe que sincroniza los estilos del host (`IframeConfig.syncHostStyles`) [V], viewports configurables [D], campos `richtext` (Tiptap) y `slot` (anidamiento) [D], campos `external` para elegir datos externos [D], `resolveData`/`resolveAllData` para datos dinámicos [D], permisos por componente [D], plugins y _overrides_ de la interfaz [D], atajos y `History` [V].

### 2.6 Brecha frente a Elementor y cómo se cubre

| Capacidad tipo Elementor                                                      | Puck                                                                                                            | Plan                                                                                                                                                                                                   |
| ----------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Arrastrar y soltar, estructura en árbol, edición en contexto                  | Sí                                                                                                              | Nativo.                                                                                                                                                                                                |
| Edición de texto directamente sobre la página                                 | Parcial: `InlineTextField` expuesto desde 0.24.0 [V]                                                            | Usar campos en línea para títulos y párrafos.                                                                                                                                                          |
| Vista escritorio / tableta / móvil                                            | Sí (iframe a 360/768/1280/ancho completo) [D]                                                                   | Nativo.                                                                                                                                                                                                |
| **Valores distintos por breakpoint** (columnas, alineación, ocultar en móvil) | **No**: los tipos no contienen "responsive" ni "breakpoint" [V]; los viewports solo cambian el ancho del iframe | Campo personalizado `responsive<T>` que guarda `{ base, md, lg }` y se traduce a **variables CSS + media/container queries** (nunca clases generadas desde datos, ver 6.9). Solo para 5–6 propiedades. |
| Plantillas de página y secciones reutilizables                                | No                                                                                                              | Tablas `page_templates` y `cms_blocks`; componente `ReusableBlock { blockId }` que renderiza el JSON guardado (enlazado) o se inserta como copia.                                                      |
| Biblioteca de medios                                                          | No (campos `external`/personalizados)                                                                           | Módulo de medios propio (6.3) y un campo `MediaPicker` que guarda `{ mediaId, path, alt… }`.                                                                                                           |
| Borradores, versiones, publicar, programar                                    | No en OSS (Puck Cloud sí, de pago) [D]                                                                          | `page_versions` + `publish_at` + tarea `schedule:run` (ya existe en Plesk, DEPLOY-PLESK §5).                                                                                                           |
| Permisos por rol                                                              | Banderas en el editor [V]                                                                                       | El rol `editor` se mapea a banderas; **se hace cumplir en Laravel** (6.8).                                                                                                                             |
| Estilos libres, CSS personalizado, animaciones por widget                     | No                                                                                                              | **Se rechaza a propósito** (6.9): tokens y variantes.                                                                                                                                                  |
| Globales (encabezado, pie, barra de aviso)                                    | No                                                                                                              | `site_globals` (6.7).                                                                                                                                                                                  |
| Formularios, popups, mapas, carruseles                                        | No                                                                                                              | Bloques propios, con una lista cerrada.                                                                                                                                                                |
| Generación con IA                                                             | Puck AI es de pago (Cloud) [D]                                                                                  | Opcional: ya existe `TranslationService` (Claude) para traducir es↔en.                                                                                                                                 |
| Interfaz del editor en español                                                | Solo inglés de EE. UU. incluido; el español se aporta como diccionario [D]                                      | Archivo `puck-dictionary.es.ts` (unas pocas decenas de claves).                                                                                                                                        |

### 2.7 Riesgos de Puck y mitigaciones

| Riesgo                                                                                                                               | Mitigación                                                                                                                                                                                                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Versión 0.x: cambios entre minors                                                                                                    | Versión exacta en `package.json`; pruebas de contrato del JSON; leer `CHANGELOG.md` antes de subir; el campo `schema` del sobre permite migraciones propias.                                                                                                                                |
| Cadena de suministro: `@puckeditor/core` depende de `@puckeditor/cli: "latest"` (sin fijar), `happy-dom`, `@vercel/detect-agent` [V] | `npm ci` con lockfile, revisar el árbol resuelto (`npm ls`) al actualizar, `npm audit`; el editor solo se carga en el panel.                                                                                                                                                                |
| El editor pide la fuente Inter a `cdn.puck.run` (cambio de 0.24.2) [V]                                                               | Sobrescribir/ocultar la fuente con la del sitio en la hoja del editor; revisar por privacidad. **No verifiqué** si hay una opción para desactivarlo [NV].                                                                                                                                   |
| Peso del editor: 320 kB gzip [V]                                                                                                     | Solo en rutas `/admin/cms/*`, importado dinámicamente; el sitio público usa el entry RSC (sin JavaScript de cliente para bloques estáticos).                                                                                                                                                |
| Accesibilidad del HTML generado: no hay auditoría de Puck                                                                            | Los bloques los escribimos nosotros: encabezados con `as` separado del tamaño visual, `alt` obligatorio o casilla "decorativa", contraste con tokens (texto negro sobre dorado), pruebas con `axe-core` 4.14.1 + `@axe-core/playwright` 4.14.1 (MPL-2.0) [V] sobre cada bloque y plantilla. |
| Cliente espera "libertad total"                                                                                                      | Acordar el alcance (6.9) antes de empezar.                                                                                                                                                                                                                                                  |
| Plan B si Puck se estanca                                                                                                            | El JSON es nuestro y los componentes son nuestros: migrar a otro editor (p. ej. Craft.js) significa reescribir la UI de edición, no el contenido ni el render [E].                                                                                                                          |

---

## 3. Parte B — Módulo SEO tipo Yoast

### 3.1 Qué hacen Yoast SEO y Rank Math

**Yoast SEO** (lista oficial de funciones, gratis vs Premium [D]):

| Área                            | Funciones                                                                                                                                                                    |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Análisis de contenido           | Análisis SEO y de legibilidad (gratis y Premium); densidad de palabra clave, palabras función, palabra clave ya usada; complejidad de palabras y tiempo de lectura (Premium) |
| Vistas previas                  | Google (gratis); redes sociales (Premium)                                                                                                                                    |
| Contenido pilar (_cornerstone_) | Buscador de contenido pilar desactualizado (Premium)                                                                                                                         |
| Schema                          | Datos estructurados; bloques de FAQ y How-to                                                                                                                                 |
| Migas de pan                    | Gratis y Premium                                                                                                                                                             |
| Redirecciones                   | **Gestor de redirecciones, solo Premium**, con importación/exportación CSV                                                                                                   |
| Enlaces internos                | Bloques internos (gratis); **sugerencias** de enlaces internos (Premium)                                                                                                     |
| Sitemaps                        | XML (gratis)                                                                                                                                                                 |
| Robots                          | Meta robots por página, editor de `robots.txt`, `llms.txt` (gratis)                                                                                                          |
| Canonical                       | Etiqueta canonical                                                                                                                                                           |
| Variables                       | Variables de plantilla de metadatos (gratis)                                                                                                                                 |
| Otros                           | Migración desde otros plugins; REST API; panel de control; IA (Premium)                                                                                                      |

**Rank Math**: la lista de funciones **no pude obtenerla de su sitio** (la página `/features/` devolvió 404 y la búsqueda solo trajo páginas comerciales). Lo que sí aparece en fuentes comerciales: módulo avanzado de redirecciones y generador de schema en PRO, registro de errores 404, SEO local. **[NV]** para la matriz exacta gratis/PRO; no la usé como base de la especificación.

### 3.2 Código abierto reutilizable

#### npm (todo [V])

| Paquete                                        | Versión                        | Licencia                                     | Última publicación      | Decisión                                                                                                                                                |
| ---------------------------------------------- | ------------------------------ | -------------------------------------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `yoastseo`                                     | 3.7.0                          | **GPL-3.0**                                  | 2026-11-19              | **No incrustar** (3.3). Sí leerlo como referencia de umbrales.                                                                                          |
| `@yoast/analysis-report`, `@yoast/style-guide` | 2.0.0-alpha.2 / 0.14.0-alpha.1 | GPL-3.0                                      | 2026-03-20              | No.                                                                                                                                                     |
| `next-seo`                                     | 7.3.0                          | MIT                                          | 2026-07-29              | No hace falta: la API de metadata de Next lo cubre.                                                                                                     |
| `schema-dts`                                   | 2.1.0                          | Apache-2.0                                   | 2026-10-02              | **Sí** (solo tipos, `devDependency`).                                                                                                                   |
| `next-sitemap`                                 | 4.2.3                          | MIT                                          | **2023-09-06**          | No: abandonado, y `sitemap.ts` nativo ya se usa.                                                                                                        |
| `stopword`                                     | 3.1.5                          | MIT                                          | 2025-06-13              | **Sí**, pero su lista española (`spa`) es **corta: 59 palabras** (comprobado); se amplía con una lista propia de artículos, preposiciones y pronombres. |
| `natural`                                      | 8.2.6                          | MIT                                          | 2026-10-26              | No para el cliente (13 MB); su stemmer español **no verificado** [NV].                                                                                  |
| `snowball-stemmers`                            | 0.6.0                          | ISC                                          | 2022-06-26              | No (sin mantenimiento).                                                                                                                                 |
| `hyphen`                                       | 1.14.1                         | MIT                                          | 2026-01-16              | Posible para un contador de sílabas con patrones del español; ver 3.5.3 (se prefiere un contador por reglas propio).                                    |
| `node-html-parser` / `parse5`                  | 9.0.15 / 8.1.1                 | MIT                                          | 2026-12-07 / 2026-11-07 | `node-html-parser` para la auditoría HTML en servidor (fase 2).                                                                                         |
| `sanitize-html` / `isomorphic-dompurify`       | 2.18.2 / 4.10.0                | MIT / MIT (DOMPurify: MPL-2.0 OR Apache-2.0) | 2026-11-11 / 2026-12-04 | Una de las dos para el texto enriquecido (6.8).                                                                                                         |
| `reading-time`                                 | 1.5.0                          | MIT                                          | 2022-06-26              | No: se calcula con el recuento de palabras propio.                                                                                                      |

No existe una librería permisiva madura para legibilidad en español: `text-readability-ts`, `textlens` y similares son inglés o sin mantenimiento [V]. Se implementa la fórmula de Szigriszt-Pazos (3.5.3).

#### Composer — compatibilidad con **PHP 8.2.12 + Laravel 12** (prueba `composer require --dry-run`, [V])

Para cada paquete: la versión más reciente que **sí resuelve** y, si hay una más nueva que no, por qué.

| Paquete                                                              | Mejor versión instalable hoy             | Última publicada                    | ¿Se recomienda?                                                                                      |
| -------------------------------------------------------------------- | ---------------------------------------- | ----------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `ralphjsmit/laravel-seo`                                             | 1.8.3 (MIT)                              | 1.8.3                               | No: pensado para modelos Eloquent y para Blade; nuestro front es Next.                               |
| `artesaos/seotools`                                                  | v1.4.1 (MIT)                             | v1.4.1                              | No: genera etiquetas en Blade.                                                                       |
| `spatie/laravel-sitemap`                                             | 8.0.0                                    | 8.2.0 (**`php ^8.4`**)              | No: el sitemap lo genera Next desde un índice de la API.                                             |
| `spatie/laravel-missing-page-redirector`                             | 2.12.0                                   | 2.12.0                              | No: actúa en 404 de rutas de Laravel; la API no sirve páginas.                                       |
| `spatie/laravel-medialibrary`                                        | 11.23.16                                 | 11.23.16                            | No: exige modelos Eloquent con `HasMedia`; usamos el puerto `FileStorage` existente.                 |
| `spatie/laravel-permission`                                          | 6.25.0                                   | 8.6.0 (**`^8.3`**)                  | No hace falta: basta añadir `editor` al enum `UserRole`.                                             |
| `spatie/laravel-activitylog`                                         | 4.12.3                                   | 5.1.7 (**`^8.4`**)                  | No: ya existe el puerto `AuditLog`.                                                                  |
| `spatie/laravel-translatable`                                        | 6.11.4                                   | 6.15.0 (**`^8.4`**)                 | No: contenido por idioma = una fila por idioma.                                                      |
| `spatie/laravel-query-builder`                                       | 6.4.4                                    | 7.3.10 (**`^8.4`**)                 | No: los repositorios usan el query builder de Laravel.                                               |
| `spatie/schema-org`                                                  | 4.0.2                                    | 5.0.2 (**`^8.4`**)                  | No: JSON-LD se arma en TypeScript.                                                                   |
| `spatie/laravel-responsecache`                                       | 7.7.2                                    | 8.7.0 (**`^8.4`**)                  | Innecesario: la caché es la de Next y las cabeceras `ETag`.                                          |
| `spatie/image` / `intervention/image` / `league/glide`               | 3.9.7 / **3.11.10** / 3.2.0              | 3.9.10 / 4.4.3 / 4.2.1 (**`^8.3`**) | **`intervention/image` 3.x para derivados de medios** (MIT; GD ya está en el entorno de desarrollo). |
| `mews/purifier` (+ `ezyang/htmlpurifier` v4.19.1, LGPL-2.1-or-later) | 3.4.4                                    | 3.4.4                               | **Opcional**: sanear el HTML del texto enriquecido en el servidor.                                   |
| `spatie/laravel-health` / `spatie/laravel-backup`                    | 1.42.0 / 9.3.6                           | 1.42.0 / 10.5.1 (**`^8.4`**)        | Recomendados para operación (respaldo de BD y `storage/`); no son parte del CMS.                     |
| `filament/filament`                                                  | v5.12.5 y v4.17.5 (requieren `ext-intl`) | v5.12.5                             | No (4.3).                                                                                            |
| `statamic/cms`, `area17/twill`, `orchid/platform`                    | v6.44.2, 3.6.0, 14.53.0                  | —                                   | No (2.4).                                                                                            |

### 3.3 Yoast y la licencia GPL: ¿se puede usar en un proyecto cerrado o comercial?

**Hechos [V]**: `yoastseo` 3.7.0 declara `"license": "GPL-3.0"` en su `package.json`; el repositorio `Yoast/wordpress-seo` trae `license.txt` con la **GPL v3** y `packages/yoastseo/LICENSE` también.
El texto de la GPL v3 dice que "la mera interacción con un usuario a través de una red, sin transferencia de una copia, no es _conveying_" (§0) y que se puede ejecutar y modificar sin condiciones mientras no se **transmita** una copia (§2); si se transmite una obra basada en el programa, **toda la obra** debe ir bajo GPL (§5). La cláusula de red (AGPL §13) existe solo en la AGPL.

**Análisis [E, no es asesoría legal]**:

1. Ejecutarlo **solo en el servidor** (Next/Laravel) y devolver resultados no transmite el código. Aun así quedaría ligado a una pieza GPL en el proyecto.
2. El análisis de Yoast es interactivo en el navegador (el editor corre mientras se escribe). Servir `yoastseo` en el JavaScript del panel **entrega una copia al navegador de cada administrador**: es el caso más claro de _conveying_, y la obra combinada (nuestro panel) tendría que licenciarse bajo GPL.
3. Aunque el único destinatario fuera el cliente, **entregarle un producto que incorpora código GPL** también es transmitirlo, y el cliente adquiere el derecho de redistribuirlo.
4. Por tanto, **no es compatible con un proyecto cerrado/comercial** salvo que se acepte licenciar el panel bajo GPL o se obtenga una licencia distinta de Yoast (no existe una oferta pública [NV]).

**Decisión**: no incluir `yoastseo` ni sus listas de palabras. Se reimplementa el motor con **comprobaciones y umbrales como ideas funcionales** (documentados abajo, leídos del repositorio de Yoast solo como referencia), con **código, textos y listas propias**. No se copia código, expresiones regulares ni listas de palabras de Yoast; las palabras de transición en español y los mensajes se redactan desde cero. Conviene que quien implemente no abra el código fuente de `yoastseo` mientras escribe el motor (práctica de sala limpia) [E]. Hay que evitar también el nombre y la marca Yoast en la interfaz.

### 3.4 Construir vs reutilizar

| Pieza                                                              | Decisión                               | Motivo                                                               |
| ------------------------------------------------------------------ | -------------------------------------- | -------------------------------------------------------------------- |
| Metadatos (`title`, `description`, canonical, robots, OG, Twitter) | Reutilizar API de Next                 | Ya existe y está probada (`openGraphFor`, `pageAlternates`).         |
| Sitemap, robots, manifest                                          | Reutilizar API de Next; extender datos | `sitemap.ts` ya existe; solo falta el índice de páginas del builder. |
| JSON-LD                                                            | Construir con tipos `schema-dts`       | `jsonLd()` ya existe.                                                |
| Motor de análisis (palabra clave, legibilidad)                     | **Construir**                          | GPL de Yoast; se necesita adaptar al español.                        |
| Vistas previas SERP y redes                                        | **Construir**                          | Son componentes pequeños.                                            |
| Plantillas de título/descripción con variables                     | **Construir**                          | Pocas reglas; vive en la API para que haya una sola fuente.          |
| Gestor de redirecciones y registro de 404                          | **Construir**                          | Tablas MySQL y `proxy.ts`.                                           |
| Sitemap de Laravel, redirector de Spatie, paquetes SEO de Blade    | No usar                                | No aplican a una API sin vistas.                                     |
| Enlaces internos sugeridos                                         | Construir (fase 2)                     | Búsqueda en `pages` y catálogo.                                      |

### 3.5 Especificación funcional del módulo

#### 3.5.1 Campos por página/entidad (`seo_meta`)

Aplican a: páginas del builder, perfiles de aliado, landings de zona y de ocasión, y el listado `/allies`.

| Campo                              | Tipo               | Notas                                                                                              |
| ---------------------------------- | ------------------ | -------------------------------------------------------------------------------------------------- |
| `seo_title`                        | texto, ≤ 160       | Admite variables (3.5.2). Vacío = plantilla del tipo.                                              |
| `meta_description`                 | texto, ≤ 320       | Idem.                                                                                              |
| `focus_keyphrase`                  | texto, ≤ 100       | Una principal (fase 1); hasta 4 relacionadas (fase 2).                                             |
| `slug` / ruta                      | texto              | Editable en páginas; de solo lectura en aliados. Cambiarlo crea una redirección automática.        |
| `canonical_url`                    | URL                | Vacío = la propia URL con prefijo de idioma. Debe ser absoluta y de nuestro dominio.               |
| `robots_index`, `robots_follow`    | casillas           | Por defecto `index, follow`.                                                                       |
| `robots_advanced`                  | JSON               | `noarchive`, `nosnippet`, `noimageindex`, `max-snippet`, `max-image-preview`, `max-video-preview`. |
| `og_title`, `og_description`       | texto              | Vacío = título/descripción SEO.                                                                    |
| `og_image_media_id`                | medio              | Recomendado 1200×630; vacío = imagen del sitio.                                                    |
| `twitter_card`                     | enumeración        | `summary_large_image` por defecto.                                                                 |
| `schema_type` y `schema_overrides` | enumeración + JSON | Tipo por plantilla de página (3.5.5).                                                              |
| `breadcrumb_title`                 | texto              | Vacío = título de la página.                                                                       |
| `cornerstone`                      | casilla            | Contenido pilar: umbrales más estrictos (3.5.3).                                                   |
| `sitemap_include`                  | casilla            | `false` si `noindex`.                                                                              |
| `analysis_*`                       | números + JSON     | Puntaje SEO, puntaje de legibilidad e instantánea del último análisis (para tableros).             |

Prioridad de la imagen para compartir: OG propia → imagen destacada de la página → primera imagen del contenido → imagen del sitio. **Google no publica una longitud recomendada de título ni de descripción** [D]: los umbrales de caracteres y píxeles de abajo son convenciones de la industria, no reglas de Google.

#### 3.5.2 Plantillas con variables

Plantillas por tipo de entidad e idioma (`seo_templates`), evaluadas **en la API** para que haya una sola fuente de verdad. Variables:

`%%title%%`, `%%sitename%%`, `%%sep%%`, `%%excerpt%%`, `%%zone%%`, `%%ally_name%%`, `%%ally_type%%` (chef, mixólogo, sommelier), `%%cuisine%%`, `%%price_from%%`, `%%occasion%%`, `%%page%%` (número de página en listados), `%%currentyear%%`.

Ejemplos: perfil de aliado `"%%ally_name%% · %%ally_type%% privado en %%zone%% %%sep%% %%sitename%%"`; zona `"Chefs privados en %%zone%% %%sep%% %%sitename%%"`. Reglas: variable desconocida → se omite; separadores duplicados se colapsan; la marca se escribe `ChefConnectMX` (en `BRAND-AND-SEO.md` se detectó la inconsistencia con `ChefconnectMX`).

#### 3.5.3 Panel de análisis (semáforo)

**Puntaje por comprobación** (convención de Yoast documentada, 0–9): rojo ≤ 4, naranja 5–7, verde 8–9. **Puntaje global** = suma de puntajes ÷ (n comprobaciones × 9) × 100, redondeado. Se calcula por separado SEO y legibilidad. [D] sobre la convención; la implementación es nuestra.

El análisis se ejecuta **en el navegador, en un _web worker_**, a cada pausa de escritura (debounce de 500 ms) sobre un `Paper` extraído del JSON de Puck: cada componente declara cómo aporta texto (`seo.text`, `seo.heading`, `seo.image`, `seo.link`). Así no hace falta renderizar HTML para analizar. En fase 2, una auditoría HTML en servidor sobre la página publicada.

Normalización para español: minúsculas, quitar tildes (NFD) **solo para comparar** (no al mostrar), tratar `ñ` como letra, singular/plural y género mediante una reducción sencilla de sufijos, y filtrar palabras función con `stopword` (`spa`, 59 palabras) más una lista propia ampliada. Se comparan palabras de contenido de la frase clave.

**Comprobaciones SEO** (umbrales tomados como referencia de la documentación de Yoast [D]; se aplican ajustes por plantilla):

| #   | Comprobación                                        | Verde                                                      | Naranja                                                           | Rojo                                                  |
| --- | --------------------------------------------------- | ---------------------------------------------------------- | ----------------------------------------------------------------- | ----------------------------------------------------- |
| 1   | Frase clave en el **título SEO**                    | Frase exacta al inicio                                     | Todas las palabras de contenido, no al inicio                     | No aparece o no hay título/frase                      |
| 2   | Frase clave en la **meta descripción**              | Al menos 1 coincidencia                                    | —                                                                 | 0 coincidencias o no hay                              |
| 3   | Frase clave en el **slug**                          | Frases de 1–2 palabras: todas; más largas: más de la mitad | Faltan palabras                                                   | No hay slug/frase                                     |
| 4   | Frase clave en el **H1** (propia, no de Yoast)      | Todas las palabras de contenido                            | Parcial                                                           | Ninguna                                               |
| 5   | Frase clave en la **introducción** (primer párrafo) | Todas las palabras en una misma oración                    | En el párrafo pero no en una oración                              | No aparece                                            |
| 6   | **Densidad** de la frase clave (≥ 100 palabras)     | 0.5 %–3 %                                                  | —                                                                 | < 0.5 % o > 3 % (> 4 % muy mal)                       |
| 7   | Densidad en textos de 51–99 palabras                | 1–2 apariciones                                            | —                                                                 | 0 o ≥ 3                                               |
| 8   | Frase clave en **subtítulos** H2/H3                 | Entre 30 % y 75 % reflejan el tema                         | —                                                                 | < 30 %, > 75 %, o texto > 300 palabras sin subtítulos |
| 9   | **Longitud de la frase clave**                      | 1–4 palabras de contenido                                  | 5–8                                                               | > 8                                                   |
| 10  | Frase clave en **alt** de imágenes                  | Al menos una; sin sobreuso                                 | —                                                                 | Más de 2 apariciones en una imagen (relleno)          |
| 11  | Frase clave **usada antes** en otra página          | No usada                                                   | Una vez                                                           | Más de una vez                                        |
| 12  | **Longitud del texto**                              | ≥ 300 palabras                                             | 250–299                                                           | < 250 (pilar: ≥ 900 verde)                            |
| 13  | **Longitud de la meta descripción**                 | > 120 y < 157 caracteres                                   | ≤ 120 o ≥ 157                                                     | Vacía                                                 |
| 14  | **Ancho del título SEO**                            | ≤ 600 px                                                   | —                                                                 | > 600 px o vacío                                      |
| 15  | **Un solo H1**                                      | Exactamente uno                                            | —                                                                 | Cero o más de uno                                     |
| 16  | **Imágenes** presentes                              | ≥ 1                                                        | —                                                                 | Ninguna                                               |
| 17  | **Alt** en todas las imágenes                       | Todas (decorativas marcadas con `alt=""` explícito)        | Alt ≤ 10 o ≥ 200 caracteres, duplicados, frases como "imagen de…" | Falta alt o es un nombre de archivo ("IMG_1234")      |
| 18  | **Enlaces internos**                                | ≥ 1 seguido                                                | Solo `nofollow`                                                   | Ninguno                                               |
| 19  | **Enlaces salientes**                               | ≥ 1 seguido (apagable por plantilla)                       | Todos `nofollow`                                                  | Ninguno (apagado en landings transaccionales)         |
| 20  | **Robots / canonical** (propia)                     | Indexable y canonical válido                               | Canonical a otra URL                                              | `noindex` en página publicada y en sitemap            |
| 21  | **Imagen para compartir** (propia)                  | ≥ 1200×630 definida                                        | Usa la del sitio                                                  | —                                                     |
| 22  | **Traducción hermana** (propia)                     | Existe es↔en y están enlazadas con `hreflang`              | Falta la traducción                                               | —                                                     |

Las comprobaciones 6–8 y 12 se desactivan o suavizan en plantillas "landing" dominadas por widgets dinámicos (listados de aliados), donde el texto propio es corto [E].

**Comprobaciones de legibilidad (español)**:

| #   | Comprobación                                                                       | Verde                                     | Naranja                | Rojo                                                  |
| --- | ---------------------------------------------------------------------------------- | ----------------------------------------- | ---------------------- | ----------------------------------------------------- |
| 1   | **Longitud de oración** (límite en español: 25 palabras; Yoast usa 25 para ES [D]) | ≤ 25 % de oraciones por encima del límite | 25 %–30 %              | > 30 %                                                |
| 2   | **Longitud del párrafo**                                                           | ≤ 150 palabras                            | 150–200                | > 200                                                 |
| 3   | **Distribución de subtítulos**                                                     | Textos ≤ 300 palabras, o secciones < 300  | Secciones de 300–350   | Texto > 300 palabras sin subtítulos o secciones > 350 |
| 4   | **Palabras de transición** (lista española propia; textos > 200 palabras)          | ≥ 30 % de oraciones                       | 20 %–30 %              | < 20 %                                                |
| 5   | **Oraciones consecutivas** que empiezan con la misma palabra                       | < 3 seguidas                              | —                      | ≥ 3                                                   |
| 6   | **Voz pasiva** (fase 2; "ser + participio")                                        | ≤ 10 %                                    | 10 %–15 %              | > 15 %                                                |
| 7   | **Índice de legibilidad INFLESZ**                                                  | ≥ 55 ("Normal")                           | 40–55 ("Algo difícil") | < 40 ("Muy difícil")                                  |
| 8   | **Presencia de texto**                                                             | ≥ 50 palabras                             | —                      | menos                                                 |

**Índice INFLESZ [D]**: se calcula con la fórmula de **Szigriszt-Pazos**: `IFSZ = 206.835 − 62.3 × (sílabas / palabras) − (palabras / oraciones)`. La escala INFLESZ (Barrio-Cantalejo y cols., 2008) es: Muy difícil < 40; Algo difícil 40–55; Normal 55–65; Bastante fácil 65–80; Muy fácil > 80. Los puntos de corte del semáforo (55 y 40) son **elección mía**; para textos de hospitalidad conviene aspirar a ≥ 65 [E].
La fórmula de **Fernández Huerta** (1959) se cita en fuentes como `L = 206.84 − 0.60·P − 1.02·F`, pero la definición exacta de `F` (frases por 100 palabras o palabras por frase) es ambigua entre las fuentes consultadas: **no la uso** [NV].
**Contador de sílabas**: se implementa por reglas (diptongos, triptongos, hiatos con vocal tónica acentuada, `h` intermedia, `y` final). En npm no encontré un paquete mantenido de sílabas para español: los que aparecen (`syllable`, `syllables`) son de inglés [V]; `hyphen` 1.14.1 trae patrones de guionado del español, pero su exactitud como contador silábico no la comprobé [NV]. Debe llevar un banco de pruebas de unas 200 palabras con sílabas conocidas.

Cada comprobación devuelve `{ id, estado, puntaje, claveDeMensaje, parámetros, bloqueAfectado? }` para que el panel enlace con el bloque (clic → selecciona el bloque en el lienzo). Los textos de ayuda vienen de `messages/es.json` y `messages/en.json` (regla de idioma del proyecto).

#### 3.5.4 Vistas previas

- **Google escritorio y móvil**: título con **ancho en píxeles** (medido con `canvas.measureText` con la fuente que Google usa en resultados; el valor exacto del tamaño de fuente **no lo verifiqué** [NV]), URL con migas de pan, descripción con corte a unos 156 caracteres. Mostrar la advertencia de que Google puede reescribir títulos y descripciones [D].
- **Redes**: tarjeta de Facebook/WhatsApp/LinkedIn (imagen 1200×630, título, descripción, dominio) y tarjeta de X (`summary_large_image`). Los límites de caracteres por red **no se verificaron** [NV]: se muestran truncados con CSS, sin prometer cifras.
- Indicador de la imagen: tamaño, relación de aspecto y peso (aviso si > 300 KB [E]).

#### 3.5.5 Schema por tipo de página para este negocio

JSON-LD generado en el servidor (Next) a partir de los datos, no escrito a mano. Siempre debe coincidir con lo visible en la página.

| Página                          | Tipos                                                                                                              | Notas                                                                                                                                                                                                                                                                                                                                                  |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Todo el sitio                   | `Organization` (+ `WebSite`)                                                                                       | `name`, `url`, `logo`, `sameAs`, `contactPoint`. Ya existe `Organization`. Solo añadir `LocalBusiness` si la empresa tiene dirección pública: **Google exige `name` y `address`** para LocalBusiness [D].                                                                                                                                              |
| Perfil de aliado                | `Person` + `Service` (`provider` → la `Person`, `areaServed` → zonas, `offers` → `Offer` con `priceCurrency: MXN`) | **No** marcar al aliado como `LocalBusiness`: exigiría una dirección y los chefs son servicio a domicilio sin local. Ya existe `Service`.                                                                                                                                                                                                              |
| Reseñas del aliado              | `Review` y `AggregateRating` dentro de `Service`, solo con reseñas reales visibles                                 | Los tipos elegibles para estrellas en Google no incluyen `Service` ni `Person`; y las reseñas "propias" sobre `Organization`/`LocalBusiness` no son elegibles [D]. Incluirlas es válido y útil para comprensión, **no esperar estrellas**. Requisitos de Google: `author` con nombre < 100 caracteres, `ratingValue`, `ratingCount`/`reviewCount` [D]. |
| Zona y ocasión                  | `CollectionPage` + `ItemList` de aliados                                                                           | Útil para comprensión; no genera un resultado enriquecido propio [E].                                                                                                                                                                                                                                                                                  |
| Todas las páginas con jerarquía | `BreadcrumbList`                                                                                                   | Mínimo 2 elementos; `item` y `name`; el último puede omitir `item` [D].                                                                                                                                                                                                                                                                                |
| Preguntas frecuentes            | `FAQPage` **opcional**                                                                                             | **Google dejó de mostrar este resultado enriquecido el 2026-05-07** [D]. Mantener el bloque FAQ por UX; el JSON-LD pasa a ser opcional y se puede apagar por defecto. Google no pidió retirar el marcado existente (fuentes secundarias).                                                                                                              |

Validación: pruebas unitarias que comprueban propiedades requeridas por tipo; verificación manual con la herramienta de Google; el módulo no depende de la herramienta para compilar.

#### 3.5.6 Breadcrumbs, canonical, robots, hreflang

- **Breadcrumbs**: jerarquía por `pages.parent_id` y por tipo de entidad (Inicio › Zonas › Sayulita; Inicio › Chefs › Ana); se muestran en la interfaz y alimentan `BreadcrumbList`.
- **Canonical**: autorreferente con prefijo de idioma (`pageAlternates()` ya lo hace); `canonical_url` solo para casos excepcionales. En listados con filtros (`?cocina=…`), canonical a la URL sin parámetros.
- **Robots**: `index/follow` por defecto; `noindex` en páginas utilitarias; las páginas `noindex` salen del sitemap.
- **hreflang**: `es`, `en`, `x-default` (ya implementado). Cada página del builder lleva su `translation_group_id`: el `hreflang` solo se emite cuando ambas versiones están **publicadas**.

#### 3.5.7 Sitemap y `robots.txt`

- `sitemap.ts` (ya existe) se amplía con el índice de páginas del builder (`GET /cms/pages/index`). Google **ignora `priority` y `changefreq`** y usa `lastmod` solo si es consistentemente exacto [D]: conviene **quitar `priority`** del sitemap actual y emitir `lastmod` real. Límite de 50 000 URL / 50 MB por archivo [D] (no es problema aquí).
- `robots.ts` lee `GET /seo/settings` (texto adicional editable, ubicación del sitemap). `llms.txt` es opcional (Yoast lo ofrece como función gratuita [D]); no se prioriza.

#### 3.5.8 Redirecciones y 404

- Tipos: exacta, por prefijo y por expresión regular (esta última limitada y probada contra bucles). Códigos 301, 302, 307, 308, 410, 451. Conservar o no la _query string_.
- **Redirección automática** al cambiar el slug de una página (origen `auto_slug_change`).
- Importar/exportar CSV (para cargar las URL antiguas de WordPress: `/our-chefs/`, `/our-mixologists/`, `/register/`, `/login/`, `/contact/`, `/blog/`, ver `BRAND-AND-SEO.md`).
- Probador: dada una ruta, mostrar la cadena de redirecciones y alertar de bucles o cadenas de más de 1 salto.
- Registro de 404: ruta, referente, conteo, estado (abierto/ignorado/redirigido). Se ignoran rutas de bots conocidos y de archivos de WordPress (`/wp-login.php`…) para no llenar la tabla.
- Cómo consume Next: sección 6.10.

#### 3.5.9 Enlaces internos

Fase 1: bloque de **enlaces relacionados** y migas. Fase 2: al escribir, sugerencias de enlaces internos buscando por título/frase clave entre páginas y aliados (`GET /admin/seo/links/suggest`) y listado de **páginas huérfanas** (sin enlaces entrantes) calculado con la tabla `page_links`.

---

## 4. Parte C — Panel de administración y de aliados (UI)

### 4.1 Librerías: versiones y compatibilidad (todo [V])

| Pieza                        | Paquete                                                                                                                                             | Versión                             | Licencia                       | Última publicación      | React 19 / Tailwind 4                                                                                           | Decisión                                                               |
| ---------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------- | ------------------------------ | ----------------------- | --------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| Componentes base             | `shadcn` (CLI)                                                                                                                                      | 4.24.1                              | MIT                            | 2026-12-04              | Sí, actualizado para React 19 y Tailwind v4; `data-slot`, sin `forwardRef`, colores OKLCH, `tw-animate-css` [D] | **Sí**                                                                 |
| Primitivas                   | `radix-ui`                                                                                                                                          | 1.8.3                               | MIT                            | 2026-12-07              | peer React ≥ 16.8 incluyendo 19                                                                                 | **Sí**                                                                 |
| Primitivas (alterna)         | `@base-ui/react`                                                                                                                                    | 1.9.0 (estable)                     | MIT                            | 2026-10-09              | peer React 17–19                                                                                                | Alterna; no confirmé que el CLI de shadcn lo ofrezca [NV]              |
| Utilidades                   | `class-variance-authority` 0.7.1, `clsx` 2.1.1, `tailwind-merge` 3.7.3, `tw-animate-css` 1.4.0, `lucide-react` 1.88.0, `sonner` 2.0.8, `cmdk` 1.1.1 | —                                   | Apache-2.0 / MIT / ISC         | 2024-11 a 2026-12       | peer React 19                                                                                                   | **Sí** (cmdk: paleta de comandos ⌘K del panel)                         |
| Tablas                       | `@tanstack/react-table`                                                                                                                             | 9.3.1 (`latest`; alpha/beta aparte) | MIT                            | 2026-10-12              | peer `react >=18`                                                                                               | **Sí**                                                                 |
| Datos de cliente             | `@tanstack/react-query`                                                                                                                             | 5.108.6                             | MIT                            | 2026-12-06              | React 18/19                                                                                                     | Solo donde haga falta (biblioteca de medios, calendario)               |
| Virtualización               | `@tanstack/react-virtual`                                                                                                                           | 3.14.32                             | MIT                            | 2026-12-03              | React 16–19                                                                                                     | Para la cuadrícula de medios                                           |
| Filtros en URL               | `nuqs`                                                                                                                                              | 2.10.3                              | MIT                            | 2026-11-10              | `next >=14.2`, React 19                                                                                         | **Sí**                                                                 |
| Gráficas                     | `recharts`                                                                                                                                          | 3.11.3                              | MIT                            | 2026-11-29              | React 16–19                                                                                                     | **Sí**                                                                 |
| Gráficas (alterna)           | `@visx/visx`                                                                                                                                        | 4.0.0 (meta-paquete)                | MIT                            | 2026-06-11              | React 18/19                                                                                                     | No hace falta                                                          |
| Gráficas (descartada)        | `@tremor/react`                                                                                                                                     | 3.18.7                              | Apache-2.0                     | **2025-01-13**          | **peer `react ^18`** (sin React 19)                                                                             | **No**                                                                 |
| Calendario                   | `fullcalendar` + `@fullcalendar/react` + `temporal-polyfill`                                                                                        | 7.1.5 / 7.1.5 / 1.0.9               | MIT (npm)                      | 2026-11-12              | React 17–19                                                                                                     | **Sí**                                                                 |
| Calendario (alterna)         | `@schedule-x/calendar` + `@schedule-x/react`                                                                                                        | 4.9.2 / 4.1.0                       | MIT (repo)                     | 2026-11-25 / 2026-01-21 | React 16–19                                                                                                     | Alterna ligera; **no verifiqué** si algunas funciones son de pago [NV] |
| Calendario (alterna)         | `react-big-calendar`                                                                                                                                | 1.20.0                              | MIT                            | 2026-06-01              | React 16–19                                                                                                     | Más simple; menos funciones de arrastre                                |
| Selector de fechas           | `react-day-picker`                                                                                                                                  | 10.0.2                              | MIT                            | 2026-09-30              | React ≥ 16.8                                                                                                    | **Sí** (el `Calendar` de shadcn)                                       |
| Fechas                       | `date-fns`                                                                                                                                          | 4.4.0                               | MIT                            | 2026-05-29              | —                                                                                                               | **Sí**                                                                 |
| Formularios                  | `react-hook-form` / `@hookform/resolvers` / `zod`                                                                                                   | 7.93.0 / 7.0.12 / 4.6.7             | MIT                            | 2026-12                 | zod 3.25 o 4 [V]                                                                                                | **Sí** (ya en uso)                                                     |
| Orden por arrastre           | `@dnd-kit/react` (línea nueva)                                                                                                                      | 0.5.3                               | MIT                            | 2026-10-31              | React 18/19                                                                                                     | **Sí** (pre-1.0)                                                       |
| Orden por arrastre (clásico) | `@dnd-kit/core` / `@dnd-kit/sortable`                                                                                                               | 6.3.1 / 10.0.0                      | MIT                            | **2024-12**             | React ≥ 16.8                                                                                                    | Plan B estable                                                         |
| Texto enriquecido            | `@tiptap/react` + `@tiptap/starter-kit` + `@tiptap/pm`                                                                                              | 3.35.2                              | MIT                            | 2026-12-07              | React 17–19                                                                                                     | **Sí** (descripciones largas, notas)                                   |
| Texto enriquecido (alterna)  | `lexical` + `@lexical/react`                                                                                                                        | 0.54.0                              | MIT                            | 2026-12-07              | React ≥ 18                                                                                                      | No: sigue en 0.x y Tiptap ya está dentro de Puck                       |
| Subida de archivos           | `react-dropzone`                                                                                                                                    | 20.2.1                              | MIT                            | 2026-11-19              | React ≥ 18                                                                                                      | **Sí**                                                                 |
| Subida (alterna)             | `@uppy/core` / `@uppy/dashboard` / `@uppy/react`                                                                                                    | 6.3.2 / 6.0.3 / 6.1.1               | MIT                            | 2026-11                 | React 18/19                                                                                                     | No hace falta                                                          |
| Pruebas de accesibilidad     | `axe-core` / `@axe-core/playwright` / `@playwright/test`                                                                                            | 4.14.1 / 4.14.1 / 1.65.2            | MPL-2.0 / MPL-2.0 / Apache-2.0 | 2026-11/12              | —                                                                                                               | **Sí**, para panel y bloques                                           |

Notas:

- **FullCalendar 7** cambió de arquitectura: `@fullcalendar/react` 7.1.5 depende de `@fullcalendar/core` y `@full-ui/headless-calendar` (ambos MIT) y pide `temporal-polyfill` como _peer_ [V]. Los paquetes `@fullcalendar/daygrid`, `timegrid`, etc. siguen en 6.1.22 y **no** son del v7 [V]: el v7 se importa desde el paquete `fullcalendar` (`fullcalendar/daygrid`, `fullcalendar/interaction`) [V, README]. Las vistas Timeline y de recursos son de pago desde 480 USD [D]; no hacen falta para agenda de un aliado.
- **TanStack Table v9** es una versión mayor: conviene escribir una envoltura única (`DataTable`) para aislarla del resto.

### 4.2 Plantillas y repositorios de referencia (con licencia)

Datos de GitHub y de `package.json`, 2026-12-07 [V]. Todas son **MIT**, así que se puede copiar código conservando el aviso de copyright y la licencia (crear `THIRD_PARTY_NOTICES.md`).

| Repositorio                              | Estrellas       | Issues+PR | Stack                                                                                                                                                    | Uso recomendado                                                                                                                                                              |
| ---------------------------------------- | --------------- | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `shadcn-ui/ui`                           | 130 166         | 1 755     | Registro oficial de componentes y _blocks_ (sidebar, dashboards, calendario)                                                                             | **Fuente de componentes**: se copian al repo con el CLI.                                                                                                                     |
| `arhamkhnz/next-shadcn-admin-dashboard`  | 3 372           | 4         | **Next 16.5.0**, React 19.3.1, Tailwind 4.1+, TanStack Table 9.3.1, RHF 7.93, `@dnd-kit/react` 0.5.3, FullCalendar 7.1.5, `radix-ui` 1.8.2, Recharts 3.8 | **La mejor referencia**: mismas versiones que nuestro front. Copiar patrones (sidebar, tablas, calendario), no adoptar como base: no revisé su manejo de autenticación [NV]. |
| `Kiranism/next-shadcn-dashboard-starter` | 7 348           | 5         | Next 16.4.6, Tailwind 4.3.5, TanStack Table 9.3.1, `nuqs`, Clerk                                                                                         | Referencia de **tabla con filtros en la URL** (`nuqs`); ignorar Clerk.                                                                                                       |
| `satnaing/shadcn-admin`                  | 17 167          | 26        | **Vite** + TanStack Router (no Next), Tailwind 4.2                                                                                                       | Referencia de UX y de componentes; no portable tal cual a App Router.                                                                                                        |
| `TailAdmin/free-nextjs-admin-dashboard`  | — (no consulté) | —         | Next 16.4.6, Tailwind 4.1.17, FullCalendar 7.1.3                                                                                                         | Versión gratuita MIT; su diseño no sigue shadcn. Opcional.                                                                                                                   |

Descartado: `tremorlabs/tremor-npm` (16 462 estrellas, último push 2025-01-13, Apache-2.0, solo React 18). Los bloques "Tremor Raw" por copia **no los evalué** [NV].

### 4.3 Next (todo en el mismo front) vs. panel Laravel (Filament / Nova / Orchid)

| Aspecto                                                | Mantener todo en Next             | Filament v4/v5                                                                                                                                                             | Laravel Nova                                                               | Orchid                |
| ------------------------------------------------------ | --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | --------------------- |
| Versión y compatibilidad (PHP 8.2 + Laravel 12)        | n/a                               | v5.12.5 y v4.17.5 resuelven, requieren `ext-intl` [V]                                                                                                                      | no verificable: repositorio privado, Packagist sin metadatos públicos [NV] | 14.53.0 resuelve [V]  |
| Licencia                                               | n/a                               | MIT                                                                                                                                                                        | de pago [NV precio]                                                        | MIT                   |
| Marca coherente (Montserrat, dorado `#B28D42`, tokens) | Total                             | Se tematiza, pero es otra interfaz (Livewire/Alpine)                                                                                                                       | Otra interfaz (Vue)                                                        | Otra interfaz (Blade) |
| Reglas de negocio centralizadas en los casos de uso    | **Sí** (BFF → API → casos de uso) | **No sin esfuerzo**: Filament lee las filas de una tabla con **Eloquent** [D]; nuestra arquitectura prohíbe Eloquent para el negocio y exige pasar por `UseCase` + `Actor` | Orientado a modelos Eloquent [NV]                                          | Orientado a modelos   |
| Un solo despliegue                                     | Sí                                | Un panel más en el sitio de la API                                                                                                                                         | Idem                                                                       | Idem                  |
| Velocidad de arranque                                  | Más trabajo inicial               | Muy rápida para CRUD                                                                                                                                                       | Rápida                                                                     | Rápida                |
| Editor visual de páginas                               | Puck                              | No (Fabricator 4.x exige PHP 8.3 [V])                                                                                                                                      | No                                                                         | No                    |
| Autorización y auditoría                               | Casos de uso + `AuditLog`         | Duplicaría la autorización en políticas de Filament                                                                                                                        | Idem                                                                       | Idem                  |

**Recomendación**: mantener **todo en Next**. Filament sería razonable solo para tareas de operación sin reglas de negocio (por ejemplo ver registros), y aun así sería una segunda interfaz que mantener. Si el equipo igual lo quiere, instalar con `--ignore-platform-req=ext-intl` solo en pruebas; en producción habilitar `intl` en Plesk.

### 4.4 Stack recomendado y mapa de pantallas

Stack: **shadcn/ui + `radix-ui` + Tailwind 4 + TanStack Table 9 + nuqs + react-hook-form/zod + Recharts + FullCalendar 7 + `@dnd-kit/react` + Tiptap + react-dropzone + cmdk + sonner**, todo con tokens de `src/app/globals.css` (no se cambian los tokens de marca; el texto sobre dorado sigue en negro).

| Panel  | Pantalla                                                       | Componentes                                                                           | API necesaria                                                                                                                                |
| ------ | -------------------------------------------------------------- | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| Admin  | Tablero                                                        | Tarjetas, gráficas de líneas/barras (Recharts), `GET /admin/counts` existente         | **Nuevo** `GET /admin/stats/timeseries?metric=bookings\|gmv\|requests&from&to&granularity=day\|week`                                         |
| Admin  | Reservas, aliados, reseñas, reclamaciones, pagos               | `DataTable` con filtros, orden, búsqueda, columnas visibles, exportar CSV             | **Cambio**: los listados admin hoy devuelven arreglos completos; añadir `?q&status&from&to&sort&page&perPage` y responder `{ items, total }` |
| Admin  | Páginas del sitio, plantillas, bloques                         | `DataTable` + editor Puck                                                             | 6.5                                                                                                                                          |
| Admin  | Biblioteca de medios                                           | Cuadrícula virtualizada (`react-virtual`), `react-dropzone`, panel de detalle         | 6.5                                                                                                                                          |
| Admin  | SEO (ajustes, plantillas, redirecciones, 404, auditoría)       | Formularios (RHF), `DataTable`, importación CSV                                       | 6.5                                                                                                                                          |
| Admin  | Ajustes (reglas de negocio visibles, textos legales, contacto) | Formularios                                                                           | existentes + nuevos según el caso                                                                                                            |
| Aliado | Calendario (reservas + disponibilidad + bloqueos)              | FullCalendar 7: vistas semana/día/mes y selección por arrastre                        | **Nuevo** `GET /ally/calendar?from&to` (reservas y bloqueos en una respuesta); `PUT /ally/availability` existente                            |
| Aliado | Estadísticas                                                   | Recharts                                                                              | **Nuevo** `GET /ally/stats/summary?from&to`                                                                                                  |
| Aliado | Solicitudes, paquetes, platillos, fotos, perfil                | Ya existen; migrar a `DataTable`/formularios nuevos, subir fotos con `react-dropzone` | existentes                                                                                                                                   |

### 4.5 Notas de integración

- Cada tabla es un Server Component que lee la URL (`nuqs` en el cliente para el estado), pide los datos a la API desde el servidor y pasa filas al `DataTable` (cliente): no se expone el token al navegador, como ya exige la convención del proyecto.
- Textos de interfaz solo vía `messages/*.json` (regla del proyecto). El **contenido** que escriben los editores no pasa por ahí: es dato.
- Los componentes de shadcn se copian a `src/components/ui/`; ESLint ya impone la regla de dependencias, hay que permitirlos en la capa web.
- `eslint-plugin-jsx-a11y` viene con `eslint-config-next`; añadir pruebas con `@axe-core/playwright` a las pantallas del panel y a cada bloque del builder.

---

## 5. Parte D — Animación y UX premium

### 5.1 Peso medido (gzip, esbuild, `target es2022`)

Todas las cifras **[V]** (medición propia en carpeta temporal; el "neto" resta 3.5 kB de React que ya está en la app). Se midió **sin partición de código**: lo que `LazyMotion` carga en diferido queda contado dentro del total, así que el peso inicial real de esas opciones es menor que el de la tabla.

| Opción                                                      | gzip total | Neto sobre React | Observaciones                            |
| ----------------------------------------------------------- | ---------- | ---------------- | ---------------------------------------- |
| `motion/mini` → `animate()` (JS puro)                       | 3.3 kB     | 3.3 kB           | API de elementos del DOM, sin React      |
| `motion` → `inView()` solo                                  | 0.5 kB     | 0.5 kB           | Para _reveal_ al hacer scroll            |
| `motion/react-mini` → `useAnimate`                          | 6.7 kB     | ~3.2 kB          | Hook ligero                              |
| `motion/react` → `useScroll` + `useTransform` + `useInView` | 13.3 kB    | ~9.8 kB          | Efectos ligados al scroll                |
| `LazyMotion` + `m.div` **sin** funciones                    | 10.0 kB    | ~6.6 kB          | Cascarón; las funciones se cargan aparte |
| `LazyMotion` + `domAnimation` + `m.div`                     | 39.8 kB    | ~36 kB           | Lo habitual en sitios con `motion`       |
| `LazyMotion` + `domMax` (layout, arrastre)                  | 57.3 kB    | ~54 kB           | Solo si se usan layout o gestos          |
| `motion.div` completo (`motion/react`, `react-client`)      | 58.6 kB    | ~55 kB           | El más pesado                            |
| `gsap` núcleo                                               | 27.9 kB    | 27.9 kB          |                                          |
| `gsap` + `ScrollTrigger`                                    | 45.6 kB    | 45.6 kB          |                                          |
| `lenis`                                                     | 6.3 kB     | 6.3 kB           | Scroll suave                             |
| Referencia: `react-dom/client`                              | 69.1 kB    | —                | Para ver la escala                       |

### 5.2 Soporte, licencia y compatibilidad

| Tecnología                                              | Estado                                                                                                                                                                                                                                                                                                                                                                                                                               |
| ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **CSS scroll-driven animations** (`animation-timeline`) | MDN: **Baseline 2026, "Newly available"** desde octubre de 2026 [D]. No leí la tabla por navegador [NV]: usar `@supports (animation-timeline: scroll())` y dejar el contenido visible sin animación como línea base.                                                                                                                                                                                                                 |
| **View Transitions** (mismo documento)                  | caniuse (2026-12-07): Chrome 111, Edge 111, Firefox 144, Safari 18.0, iOS 18.0; uso global **93.3 %** [V]. Entre documentos: Chrome 126, Safari 18.2, Firefox 144 parcial; **88.0 %** [V].                                                                                                                                                                                                                                           |
| `<ViewTransition>` de React                             | **Estable en React 19.3** y funciona en App Router sin configuración [D]. El proyecto usa React 19.3.1 [V]. Solo se activa con `<Link>`/`router.push`/Suspense; no con la navegación del historial [D].                                                                                                                                                                                                                              |
| `prefers-reduced-motion`                                | Soporte global 97.3 % [V]. Obligatorio respetarlo (mostrar sin animación).                                                                                                                                                                                                                                                                                                                                                           |
| `motion` 15.0.1                                         | MIT; paquetes `react-client` y `react-m` para RSC y `LazyMotion` [V]. Existe "Motion+" de pago, que no se necesita [D].                                                                                                                                                                                                                                                                                                              |
| **GSAP** 3.15.1                                         | "Standard 'no charge' license" [V]: uso comercial gratuito, incluidos los plugins (ScrollTrigger, SplitText…). **Prohibido** (sin consentimiento escrito) usarlo en una herramienta que permita construir animaciones visuales y compita con Webflow [D]. Un builder con panel de animación por widget caería en esa zona gris; no se necesita. Webflow puede cambiar la licencia y la terminación obliga a destruir las copias [D]. |
| `lenis` 1.3.30                                          | MIT [V]. Secuestra el scroll nativo; afecta a ancla/buscar en la página y a tecnologías de asistencia [E].                                                                                                                                                                                                                                                                                                                           |

### 5.3 Recomendación: combinación mínima y cómo cargarla

1. **Base en CSS y HTML**: transiciones, `@starting-style`, animaciones ligadas a scroll con `animation-timeline: view()` para _reveal_ y paralaje suave, **todo dentro de `@media (prefers-reduced-motion: no-preference)`**. Peso: 0 kB de JavaScript.
2. **Transiciones de navegación**: `<ViewTransition>` de React 19.3 en los pasos clave (tarjeta de aliado → perfil). Sin dependencias.
3. **`motion` solo si CSS no alcanza**: `inView()` (0.5 kB) o `animate()` de `motion/mini` (3.3 kB) para el _fallback_ de _reveal_; evitar `motion.div` completo y `domMax`. Si algún componente interactivo necesita gestos, `LazyMotion` con `features={() => import(...)}` cargado bajo demanda.
4. **Lenis: no por defecto.** Si el cliente lo exige, cargarlo con `import()` tras `requestIdleCallback`, apagarlo con `prefers-reduced-motion` y en dispositivos táctiles, y comprobar INP.
5. **GSAP: no.** Las razones: 28–46 kB, y la cláusula de herramientas visuales competidoras.
6. **Cómo no penalizar LCP/INP**: la imagen principal (LCP) sin animación de entrada y con `priority`; las animaciones solo en elementos **por debajo del pliegue**; animar únicamente `opacity` y `transform`; ningún cambio de layout durante el _reveal_ (CLS ≤ 0.1); umbrales de Core Web Vitals "buenos": LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1 [D]. Los bloques del builder exponen **un selector corto de efectos** (ninguno, aparecer, deslizar) y no un panel libre de animaciones.

---

## 6. Arquitectura de integración propuesta

### 6.1 Vista general

```
                  EDITOR (rol editor / admin)
 Navegador ──► Next (BFF: Server Actions / Route Handlers, cookie httpOnly cc_session)
 <Puck/>              │  Authorization: Bearer <token de Sanctum>
 (cliente)            ▼
              Laravel API /api/v1  ── casos de uso (CMS, SEO, Medios) ──► MySQL / MariaDB
                      │                                                  pages · page_versions · site_globals
                      │  al publicar / programar (tarea schedule:run)    seo_meta · redirects · media_assets …
                      └─► POST {FRONTEND_URL}/api/revalidate (HMAC) ──► Next: revalidateTag(tag, 'max')

                  VISITANTE / GOOGLEBOT
 Navegador / bot ──► Next (RSC)
                       ├─ fetch API (público, con etiquetas de caché y ETag) ─► JSON de página + SEO resuelto
                       ├─ <Render config={serverConfig} data={…}/>  (Puck, en servidor) ─► HTML real
                       ├─ generateMetadata / JSON-LD / sitemap.ts / robots.ts
                       └─ proxy.ts: redirecciones 301 (instantánea de la API)
```

Regla del proyecto que se mantiene: el navegador no habla con la API; el token no llega a JavaScript. Los medios públicos se sirven desde `{mediaBaseUrl}` (`api.…/storage/…`); hay que añadir ese host a `images.remotePatterns` de `next.config.ts` (hoy solo contempla Supabase).

### 6.2 Rutas y convivencia con aliados, zonas y ocasiones (probado)

Se montó una app Next 16.5.0 de prueba con `[locale]/[type]/[slug]`, `[locale]/[...path]` y `[locale]/allies`, y se ejecutó `next build --webpack` y `next start`. Resultado **[V]**:

| URL                                               | Ruta que atendió | Resultado                                                                                            |
| ------------------------------------------------- | ---------------- | ---------------------------------------------------------------------------------------------------- |
| `/es/allies`                                      | estática         | listado de aliados                                                                                   |
| `/es/chefs/ana`, `/es/mixologists/pepe`           | `[type]/[slug]`  | aliado                                                                                               |
| `/es/nosotros` (1 segmento)                       | `[...path]`      | **página del builder**                                                                               |
| `/es/nosotros/equipo` (2 segmentos)               | `[type]/[slug]`  | **cae en la ruta de aliados** (aquí devuelve `notFound()` porque `nosotros` no es un tipo de aliado) |
| `/es/nosotros/equipo/historia` (3+)               | `[...path]`      | página del builder                                                                                   |
| `/es/chefs` (1 segmento que coincide con un tipo) | `[...path]`      | página del builder: **hay que reservar el segmento**                                                 |

La prueba usó `chefs` y `mixologists` como tipos válidos; en el proyecto los segmentos reales son `chef`, `mixologo`, `mixologist` y `sommelier` (`src/domain/ally/ally-type.ts`), y el comportamiento es el mismo. Se pudo compilar `[type]` y `[...path]` como hermanas sin error. Decisión:

1. Las páginas del builder son de **un segmento** (`/es/nosotros`, `/es/como-funciona`); más niveles se resuelven solo si el primer segmento no es un tipo de aliado.
2. Nuevo `src/app/[locale]/[...path]/page.tsx` que consulta `GET /cms/pages/resolve`.
3. En `src/app/[locale]/[type]/[slug]/page.tsx`: si `allyTypeFromUrlSegment(type)` es `null`, **no** llamar a `notFound()` sino delegar al resolutor del builder con `[type, slug]`.
4. **Segmentos reservados** (la API rechaza crear páginas cuyo primer segmento esté en la lista): los de `src/app/[locale]/*` —`allies`, `zones`, `occasions`, `admin`, `ally`, `bookings`, `login`, `register`, `forgot-password`, `reset-password`, `legal`— y los de tipo de aliado en ambos idiomas (`chef`, `mixologo`, `mixologist`, `sommelier`), más `api`, `auth`, `dev`, `_next`. **Prueba de contrato** que lista las carpetas de `src/app/[locale]` y falla si alguna no está reservada.
5. La portada `/[locale]` puede pasar al builder: `page.tsx` intenta `resolve('/')` y, si no hay página publicada, muestra la actual en código.
6. `proxy.ts` actual excluye `api|auth|_next|_vercel|dev|.*\..*`: las rutas con punto (`/post-sitemap.xml`) no pasan por el proxy; las redirecciones de ese tipo van en `redirects()` de `next.config.ts`.

### 6.3 Modelo de datos (MySQL 8 / MariaDB 10.4+, `utf8mb4`)

Convenciones del proyecto: ids `CHAR(36)` generados por la aplicación (`IdGenerator`), fechas `DATETIME(3)` UTC, JSON en columnas `JSON`, sin triggers. Migraciones nuevas con su propio prefijo de fecha (no se editan las de la fundación).

**`pages`**

| Campo                                                    | Tipo                                             | Notas                                                                             |
| -------------------------------------------------------- | ------------------------------------------------ | --------------------------------------------------------------------------------- |
| `id`                                                     | CHAR(36) PK                                      |                                                                                   |
| `translation_group_id`                                   | CHAR(36) NOT NULL                                | Une la versión es y en                                                            |
| `locale`                                                 | CHAR(2) NOT NULL                                 | `es` o `en`                                                                       |
| `path`                                                   | VARCHAR(190) NOT NULL                            | Sin prefijo de idioma (`/nosotros`, `/` para la portada). `UNIQUE (locale, path)` |
| `template`                                               | VARCHAR(40) NOT NULL                             | `default`, `landing`, `legal`, `home`                                             |
| `title`                                                  | VARCHAR(160) NOT NULL                            | Título interno y de migas                                                         |
| `status`                                                 | ENUM('draft','published','scheduled','archived') |                                                                                   |
| `published_version_id`                                   | CHAR(36) NULL                                    | FK a `page_versions`                                                              |
| `draft_version_id`                                       | CHAR(36) NULL                                    | Última versión de trabajo                                                         |
| `publish_at`, `unpublish_at`                             | DATETIME(3) NULL                                 | Programación                                                                      |
| `parent_id`                                              | CHAR(36) NULL                                    | Migas                                                                             |
| `is_system`                                              | TINYINT(1)                                       | Portada y legales: no se borran                                                   |
| `created_by`, `updated_by`                               | CHAR(36)                                         |                                                                                   |
| `created_at`, `updated_at`, `published_at`, `deleted_at` | DATETIME(3)                                      |                                                                                   |

Índices: `(status, publish_at)`, `(translation_group_id)`, `(parent_id)`.

**`page_versions`**

| Campo                      | Tipo                                 | Notas                                                    |
| -------------------------- | ------------------------------------ | -------------------------------------------------------- |
| `id`                       | CHAR(36) PK                          |                                                          |
| `page_id`                  | CHAR(36) NOT NULL                    | `UNIQUE (page_id, version_no)`                           |
| `version_no`               | INT UNSIGNED                         | Control de concurrencia optimista                        |
| `kind`                     | ENUM('autosave','draft','published') | Conservar las últimas 50 autosave y todas las publicadas |
| `content`                  | JSON NOT NULL                        | Sobre del contenido (6.4)                                |
| `content_schema`           | SMALLINT UNSIGNED                    | Versión del sobre                                        |
| `content_sha1`             | CHAR(40)                             | Evita guardar copias idénticas                           |
| `word_count`               | INT UNSIGNED                         | Para listados                                            |
| `note`                     | VARCHAR(200) NULL                    |                                                          |
| `created_by`, `created_at` |                                      |                                                          |

**`site_globals`** (`PK (key, locale)`): `key` ENUM('header','footer','announcement','contact'), `locale`, `draft` JSON, `published` JSON, `published_at`, `updated_by`, `updated_at`.

**`cms_blocks`** (reutilizables): `id`, `name`, `kind` ENUM('section','component'), `content` JSON, `thumbnail_media_id`, `created_by`, fechas. **`cms_block_usages`**: `(block_id, page_id)`, recalculada al publicar.

**`page_templates`**: `id`, `name`, `description`, `locale` NULL, `content` JSON, `thumbnail_media_id`, `is_builtin`.

**`media_folders`**: `id`, `parent_id`, `name`.

**`media_assets`**

| Campo                                     | Tipo              | Notas                                                      |
| ----------------------------------------- | ----------------- | ---------------------------------------------------------- |
| `id`                                      | CHAR(36) PK       |                                                            |
| `folder_id`                               | CHAR(36) NULL     |                                                            |
| `disk`                                    | VARCHAR(20)       | Disco de Laravel                                           |
| `path`                                    | VARCHAR(255)      | Ruta relativa, como `ally-media`                           |
| `original_name`, `mime`                   | VARCHAR           | Tipo por firma real (regla ya existente), no por extensión |
| `size_bytes`                              | BIGINT UNSIGNED   |                                                            |
| `width`, `height`                         | INT UNSIGNED NULL |                                                            |
| `sha256`                                  | CHAR(64)          | Evitar duplicados; índice                                  |
| `alt`                                     | JSON              | `{ "es": "…", "en": "…" }` (regla de contenido por idioma) |
| `title`, `caption`                        | JSON              | Idem                                                       |
| `focal_x`, `focal_y`                      | TINYINT UNSIGNED  | 0–100, recorte inteligente                                 |
| `variants`                                | JSON              | Derivados: ancho, formato (webp/avif), ruta                |
| `dominant_color`                          | CHAR(7) NULL      | Marcador de posición                                       |
| `uploaded_by`, `created_at`, `deleted_at` |                   |                                                            |

**`media_usages`**: `(asset_id, entity_type, entity_id)`, recalculada al publicar; impide borrar un medio en uso (409).

**`seo_meta`** (`UNIQUE (entity_type, entity_id, locale)`): `entity_type` ENUM('page','ally','zone','occasion','listing'), `entity_id` CHAR(36), `locale`, `seo_title` VARCHAR(160), `meta_description` VARCHAR(320), `focus_keyphrase` VARCHAR(100) (índice, para "ya usada"), `related_keyphrases` JSON, `canonical_url` VARCHAR(500), `robots_index` TINYINT(1), `robots_follow` TINYINT(1), `robots_advanced` JSON, `og_title`, `og_description`, `og_image_media_id`, `twitter_card`, `schema_type` VARCHAR(40), `schema_overrides` JSON, `breadcrumb_title`, `cornerstone` TINYINT(1), `sitemap_include` TINYINT(1), `score_seo`, `score_readability` TINYINT UNSIGNED, `analysis_snapshot` JSON, `analyzed_at`, `updated_by`, `updated_at`.

**`seo_templates`** (`PK (entity_type, locale)`): `title_tpl` VARCHAR(255), `description_tpl` VARCHAR(500), `og_title_tpl`, `og_description_tpl`, `robots_default` JSON, `schema_type`.

**`seo_settings`** (`PK key`): `value` JSON, `updated_by`, `updated_at`. Claves: nombre del sitio, separador, imagen por defecto, datos de `Organization`, verificaciones de buscadores, texto extra de `robots.txt`, `llms.txt`.

**`redirects`**

| Campo                                            | Tipo                                       | Notas                                                                 |
| ------------------------------------------------ | ------------------------------------------ | --------------------------------------------------------------------- |
| `id`                                             | CHAR(36) PK                                |                                                                       |
| `locale`                                         | CHAR(2) NULL                               | NULL = todos                                                          |
| `source_path`                                    | VARCHAR(255)                               |                                                                       |
| `source_hash`                                    | CHAR(40)                                   | `UNIQUE (locale, source_hash)` (evita límites de índice en `utf8mb4`) |
| `match_type`                                     | ENUM('exact','prefix','regex')             |                                                                       |
| `target`                                         | VARCHAR(500)                               |                                                                       |
| `status_code`                                    | SMALLINT                                   | 301, 302, 307, 308, 410, 451                                          |
| `preserve_query`                                 | TINYINT(1)                                 |                                                                       |
| `is_active`                                      | TINYINT(1)                                 |                                                                       |
| `origin`                                         | ENUM('manual','auto_slug_change','import') |                                                                       |
| `hits`                                           | BIGINT UNSIGNED, `last_hit_at` DATETIME(3) |                                                                       |
| `note`, `created_by`, `created_at`, `updated_at` |                                            |                                                                       |

**`not_found_log`**: `id` BIGINT AUTO_INCREMENT, `path_hash` CHAR(40) UNIQUE, `path` VARCHAR(500), `locale` CHAR(2) NULL, `referrer_host` VARCHAR(190) NULL, `hits` INT UNSIGNED, `first_seen_at`, `last_seen_at`, `status` ENUM('open','ignored','redirected'), `redirect_id` CHAR(36) NULL.

**`page_links`** (fase 2): `from_type`, `from_id`, `locale`, `to_path`, `to_url`, `anchor_text`, `rel`, `is_internal`, `updated_at`.

Auditoría: se usa el puerto `AuditLog` existente (cada publicación, cambio de slug, redirección y cambio de SEO).

### 6.4 Contrato del JSON de una página

```json
{
  "schema": 1,
  "puck": {
    "root": { "props": { "title": "…" } },
    "content": [
      {
        "type": "Hero",
        "props": { "id": "Hero-1a2b", "heading": "…", "image": { "mediaId": "…" } }
      }
    ],
    "zones": {}
  },
  "editor": { "puck": "0.24.2" }
}
```

`puck` es exactamente `Data` de Puck (`root`, `content`, `zones`) [V]. `schema` versiona el sobre para migraciones propias. Los medios se guardan **por `mediaId`** (no por URL): al publicar, la API resuelve rutas y `alt` y registra `media_usages`.

Validación **en Laravel** (defensa en profundidad, 6.8): tamaño ≤ 512 KB, profundidad ≤ 8, nodos ≤ 600, cada `type` ∈ lista permitida (`config/cms.php`, sincronizada con el front por una prueba de contrato), URLs solo `https:`, `mailto:`, `tel:` o relativas, longitudes máximas de texto. El BFF valida además con zod las propiedades de cada componente.

### 6.5 Endpoints nuevos para `docs/API.md`

Auth: **P** pública · **E** editor o administrador (rol nuevo `editor`) · **M** administrador · **S** servicio (cabecera `X-Internal-Key`). Estilo del contrato vigente: éxito `{ "data": … }`, error `{ "error": { "code", "message", "details" } }`; `409 concurrency_conflict` para versiones obsoletas; `422 validation_failed` con `details.fields`.

**Público — `routes/api/cms.php`**

| Método y ruta                 | Auth                | Entrada                              | Resultado (`data`)                                                                                                                                                                                                                                                                                                                        |
| ----------------------------- | ------------------- | ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /cms/pages/resolve`      | P                   | query `locale`, `path`               | `{ page: { id, locale, path, template, title, content, seo: ResolvedSeo, alternates: [{ locale, path }], breadcrumbs: [{ name, path }], publishedAt, updatedAt } }` o `{ redirect: { to, status } }`; `404 not_found`. Cabeceras `ETag` y `Cache-Control: public, max-age=60, stale-while-revalidate=600`; admite `If-None-Match` (`304`) |
| `GET /cms/pages/preview`      | P con token firmado | query `token`                        | Igual que `resolve`, con la versión de trabajo. El token caduca (≤ 30 min)                                                                                                                                                                                                                                                                |
| `GET /cms/pages/index`        | P                   | query `locale?`                      | `{ path, locale, alternates, updatedAt }[]`: solo publicadas e indexables, para el sitemap                                                                                                                                                                                                                                                |
| `GET /cms/globals`            | P                   | query `locale`                       | `{ header, footer, announcement, contact }` publicados                                                                                                                                                                                                                                                                                    |
| `GET /cms/redirects/snapshot` | P                   | `If-None-Match`                      | `{ version, rules: [{ m, s, t, c, q }] }` (`m` tipo, `s` origen, `t` destino, `c` código, `q` conserva query)                                                                                                                                                                                                                             |
| `POST /cms/not-found`         | S                   | `{ path, locale?, referrer? }`       | `204`. Limitada por IP y ruta                                                                                                                                                                                                                                                                                                             |
| `GET /seo/settings`           | P                   | —                                    | `{ siteName, separator, defaultOgImage, organization, robotsTxt, llmsTxt, verification }`                                                                                                                                                                                                                                                 |
| `GET /seo/resolve`            | P                   | query `entityType`, `slug`, `locale` | `ResolvedSeo` (título, descripción, canonical, robots, OG, Twitter, JSON-LD, hreflang) para aliados, zonas y ocasiones                                                                                                                                                                                                                    |

**Administración de contenido — `routes/api/cms-admin.php`**

| Método y ruta                                                                  | Auth | Entrada                                                                   | Resultado                                                                                          |
| ------------------------------------------------------------------------------ | ---- | ------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `GET /admin/cms/pages`                                                         | E    | `?q&status&locale&template&sort&page&perPage`                             | `{ items: CmsPageRow[], total }`                                                                   |
| `POST /admin/cms/pages`                                                        | E    | `{ locale, path, title, template, translationGroupId?, fromTemplateId? }` | `201` `{ pageId }`. `422` si el primer segmento está reservado                                     |
| `GET /admin/cms/pages/{id}`                                                    | E    | —                                                                         | `{ page, draft, published, seo, translations }`                                                    |
| `PATCH /admin/cms/pages/{id}`                                                  | E    | `{ path?, title?, template?, parentId? }`                                 | `{ redirectCreated }` (cambiar `path` crea una redirección `auto_slug_change`)                     |
| `DELETE /admin/cms/pages/{id}`                                                 | E    | —                                                                         | `null` (archiva; las páginas de sistema dan `409`)                                                 |
| `POST /admin/cms/pages/{id}/duplicate`                                         | E    | `{ locale?, path }`                                                       | `201` `{ pageId }`                                                                                 |
| `POST /admin/cms/pages/{id}/translate`                                         | E    | `{ targetLocale }`                                                        | `201` `{ pageId }` (borrador traducido con el servicio de traducción existente; requiere revisión) |
| `GET /admin/cms/pages/{id}/versions`                                           | E    | `?kind&limit`                                                             | `{ versionNo, kind, createdBy, createdAt, note, wordCount }[]`                                     |
| `GET /admin/cms/pages/{id}/versions/{versionNo}`                               | E    | —                                                                         | `{ content, … }`                                                                                   |
| `PUT /admin/cms/pages/{id}/draft`                                              | E    | `{ content, baseVersionNo, autosave }`                                    | `{ versionNo, contentSha1 }`. `409 concurrency_conflict` si otra persona guardó antes              |
| `POST /admin/cms/pages/{id}/publish`                                           | E    | `{ versionNo?, publishAt?, unpublishAt? }`                                | `{ status, publishedAt }`. Registra auditoría y dispara la revalidación                            |
| `POST /admin/cms/pages/{id}/unpublish`                                         | E    | —                                                                         | `null`                                                                                             |
| `POST /admin/cms/pages/{id}/restore`                                           | E    | `{ versionNo }`                                                           | `{ versionNo }` (nueva versión de trabajo)                                                         |
| `POST /admin/cms/pages/{id}/preview-token`                                     | E    | `{ ttlMinutes? }`                                                         | `{ url, expiresAt }`                                                                               |
| `GET\|PUT /admin/cms/globals/{key}`                                            | E    | `?locale`; `{ content }`                                                  | borrador de la global                                                                              |
| `POST /admin/cms/globals/{key}/publish`                                        | E    | `{ locale }`                                                              | `null`                                                                                             |
| `GET\|POST /admin/cms/blocks`, `GET\|PUT\|DELETE /admin/cms/blocks/{id}`       | E    | datos del bloque                                                          | CRUD de bloques reutilizables; borrar un bloque en uso da `409`                                    |
| `GET\|POST /admin/cms/templates`, `GET\|PUT\|DELETE /admin/cms/templates/{id}` | E    | datos de la plantilla                                                     | CRUD de plantillas de página                                                                       |

**Medios**

| Método y ruta                                                               | Auth | Entrada                                                                                           | Resultado                                          |
| --------------------------------------------------------------------------- | ---- | ------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| `GET /admin/media`                                                          | E    | `?q&folderId&type&sort&page&perPage`                                                              | `{ items: MediaAsset[], total }`                   |
| `POST /admin/media`                                                         | E    | `multipart`: `files[]`, `folderId?` (JPEG/PNG/WebP/AVIF/PDF por firma real; ≤ 10 MB; **sin SVG**) | `201` `{ items: MediaAsset[] }` (genera derivados) |
| `GET /admin/media/{id}`                                                     | E    | —                                                                                                 | `MediaAsset`                                       |
| `PATCH /admin/media/{id}`                                                   | E    | `{ alt: {es,en}, title, caption, folderId, focalX, focalY }`                                      | `MediaAsset`                                       |
| `DELETE /admin/media/{id}`                                                  | E    | —                                                                                                 | `null`; `409 media_in_use`                         |
| `GET /admin/media/{id}/usage`                                               | E    | —                                                                                                 | `{ entityType, entityId, label }[]`                |
| `GET\|POST /admin/media/folders`, `PATCH\|DELETE /admin/media/folders/{id}` | E    | `{ name, parentId }`                                                                              | CRUD de carpetas                                   |

**SEO y redirecciones**

| Método y ruta                                      | Auth | Entrada                                               | Resultado                                                                                                                |
| -------------------------------------------------- | ---- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `GET\|PUT /admin/seo/meta/{entityType}/{entityId}` | E    | `?locale`; campos de `seo_meta`                       | `SeoMeta`                                                                                                                |
| `GET /admin/seo/keyphrase/check`                   | E    | `?keyphrase&locale&excludeEntityType&excludeEntityId` | `{ usedBy: [{ entityType, entityId, label }] }`                                                                          |
| `GET\|PUT /admin/seo/templates`                    | M    | plantillas por tipo e idioma                          | lista                                                                                                                    |
| `GET\|PUT /admin/seo/settings`                     | M    | claves de `seo_settings`                              | objeto                                                                                                                   |
| `GET /admin/seo/audit`                             | E    | —                                                     | Resumen del sitio: sin título, sin descripción, duplicados, `noindex`, sin traducción, huérfanas, cadenas de redirección |
| `GET /admin/seo/links/suggest`                     | E    | `?q&locale`                                           | `{ title, path, type }[]`                                                                                                |
| `GET /admin/redirects`                             | E    | `?q&origin&active&page&perPage`                       | `{ items, total }`                                                                                                       |
| `POST /admin/redirects`                            | E    | campos de `redirects`                                 | `201` `{ id }`; `422` si crea un bucle                                                                                   |
| `PATCH\|DELETE /admin/redirects/{id}`              | E    | —                                                     | `null`                                                                                                                   |
| `POST /admin/redirects/import`                     | E    | `multipart` CSV (`source,target,code`)                | `{ created, skipped, errors: [{ line, message }] }`                                                                      |
| `GET /admin/redirects/export`                      | E    | —                                                     | CSV                                                                                                                      |
| `POST /admin/redirects/test`                       | E    | `{ path, locale? }`                                   | `{ chain: [{ from, to, status }], loop: boolean }`                                                                       |
| `GET /admin/seo/not-found`                         | E    | `?status&page&perPage`                                | `{ items, total }`                                                                                                       |
| `PATCH /admin/seo/not-found/{id}`                  | E    | `{ status: 'ignored' }`                               | `null`                                                                                                                   |
| `POST /admin/seo/not-found/{id}/redirect`          | E    | `{ target, statusCode }`                              | `201` `{ redirectId }`                                                                                                   |

**Paneles (tablas y gráficas)**

| Método y ruta                      | Auth | Entrada                          | Resultado                                                |
| ---------------------------------- | ---- | -------------------------------- | -------------------------------------------------------- |
| `GET /admin/stats/timeseries`      | M    | `?metric&from&to&granularity`    | `{ points: [{ date, value }] }`                          |
| `GET /ally/calendar`               | A    | `?from&to`                       | `{ bookings: [...], blocked: [...], windows: [...] }`    |
| `GET /ally/stats/summary`          | A    | `?from&to`                       | `{ requests, accepted, completed, earnings }` (centavos) |
| Cambio a listados admin existentes | M    | `?q&sort&page&perPage` + filtros | `{ items, total }` en lugar de un arreglo                |

**Ruta del front (no de Laravel)**: `POST /api/revalidate` (Route Handler de Next). Cuerpo `{ tags: string[], paths?: string[] }` con cabecera `X-Signature: HMAC-SHA256(cuerpo, REVALIDATE_SECRET)` y marca de tiempo (rechaza > 5 min). Llama a `revalidateTag(tag, 'max')`: la firma de un solo argumento está obsoleta en Next 16 [D]. Variables nuevas: `REVALIDATE_SECRET` (front y API), `INTERNAL_API_KEY` (front y API), `CMS_PREVIEW_SECRET` (API).

### 6.6 Cómo renderiza Next el JSON (ISR, revalidación y vista previa)

1. **Resolución**: `[locale]/[...path]/page.tsx` llama a `resolveCmsPage(locale, path)` (función cacheada con `React.cache` para que `generateMetadata` y la página no repitan la llamada). Usa `fetch` con `next: { tags: ['cms', 'cms:path:{locale}:{path}'], revalidate: 86400 }` y `ETag`.
2. **Dos configuraciones del mismo catálogo de componentes** (`createConfig({ mode })`):
   - `mode: 'render'` (servidor): solo `render`; los widgets dinámicos (`AllyGrid`, `ZonesGrid`, `OccasionsGrid`, `ReviewsList`, `BookingCta`) son Server Components que usan `getContainer().catalog`; los componentes con estado llevan `'use client'` en su propio archivo; **debe incluir los campos `richtext` y `slot`**, de lo contrario el texto enriquecido se renderiza como texto plano escapado y los slots no se anidan [D].
   - `mode: 'editor'` (cliente): añade `fields`, etiquetas en español y vistas previas **de ejemplo** de los widgets (un Server Component no puede ejecutarse dentro del editor cliente).
3. **Render**: `import { Render } from '@puckeditor/core'` (en servidor resuelve al entry `rsc` por la condición `react-server`) [V]; `await resolveAllData(data, config)` solo si hay `resolveData`.
4. **Metadatos y JSON-LD**: `generateMetadata` mapea `page.seo` a `Metadata` (título, descripción, `alternates` con `pageAlternates()`, `robots`, `openGraph` con `openGraphFor()`); el JSON-LD se emite con `jsonLd()`. Para bots limitados, Next espera a `generateMetadata` antes de responder; para el resto transmite el `<head>` después de la interfaz inicial [D].
5. **Publicar**: Laravel marca la versión, escribe auditoría y llama a `/api/revalidate` con las etiquetas `cms:path:{locale}:{path}`, `cms:sitemap` y, si cambió una global, `cms:globals`. La tarea `cms:publish-scheduled` (cada minuto, dentro del `schedule:run` existente) publica lo programado y hace lo mismo.
6. **Vista previa de borradores**: `POST /admin/cms/pages/{id}/preview-token` → el editor abre `/api/draft?token=…`, que valida el token, activa **Draft Mode** de Next y redirige a la página; con Draft Mode los `fetch` se saltan la caché [D] y la página pide `GET /cms/pages/preview`.
7. **Cambio obligatorio**: `src/app/[locale]/layout.tsx` declara `export const dynamic = 'force-dynamic'`, que equivale a `{ cache: 'no-store', next: { revalidate: 0 } }` en cada `fetch` [D]. Hay que quitarlo del layout y dejar `force-dynamic` solo en las páginas que lean variables de entorno por solicitud. Si se prefiere no tocarlo ahora: servir el builder por solicitud (una llamada a la API con `ETag`) y migrar a ISR después [E].
8. **Editor**: `src/app/[locale]/admin/cms/pages/[id]/edit/page.tsx` verifica sesión y rol en el servidor y monta un componente cliente con `<Puck config={editorConfig} data={…} iframe={{ syncHostStyles: true }} viewports={…} dictionary={es} onChange={autosave} onPublish={…} />`. El guardado es una Server Action que valida con zod y llama a `PUT …/draft`; ante `409` muestra "otra persona editó esta página" con opción de recargar. Sube el CSS de Tailwind al iframe con `syncHostStyles`.

### 6.7 Encabezado, pie y globales

- **Fase 1: formularios estructurados**, no lienzo. Encabezado (logotipo, menú con subniveles, botón de acción), pie (columnas de enlaces, redes, textos legales), barra de aviso (texto, enlace, vigencia) y contacto, con react-hook-form + zod y menús reordenables con `@dnd-kit/react`. Guardan borrador y se publican como las páginas (`site_globals`). Es más seguro (no se rompen landmarks ni accesibilidad) y suficiente para el 95 % de los cambios.
- **Fase 2 (opcional)**: editar encabezado y pie con el mismo Puck con un catálogo restringido (barra, menú, logotipo, columnas).
- Los componentes `SiteHeader`/`SiteFooter` siguen siendo código nuestro, alimentados por `GET /cms/globals` con la etiqueta `cms:globals`.
- Texto de la interfaz fija (etiquetas de accesibilidad, "Ver todos") sigue en `messages/*.json`.

### 6.8 Seguridad y permisos

- Rol nuevo `editor` en `UserRole` (contenido, medios y SEO; sin dinero, aliados ni reclamaciones). `M` incluye todo. Cada Server Action y Route Handler verifica sesión y rol (regla del proyecto) y la API vuelve a verificar con el `Actor` del token.
- **Banderas de Puck**: `permissions={{ drag, duplicate, delete, edit, insert }}` según el rol, solo como UX; **el cumplimiento está en Laravel** (lista de `type` permitidos por rol, tamaño y profundidad).
- **HTML del texto enriquecido**: sanear en el servidor al guardar (`mews/purifier` 3.4.4 con HTMLPurifier, LGPL-2.1-or-later: se usa como biblioteca sin modificarla) y, además, al renderizar en Next (`sanitize-html` 2.18.2). Nunca `dangerouslySetInnerHTML` con datos sin sanear; JSON-LD con `jsonLd()`, que escapa `<`.
- **Sin** bloques de HTML libre, JavaScript ni CSS personalizado. El bloque "Incrustar" solo admite proveedores de una lista (YouTube con dominio de privacidad mejorada, Google Maps) con `sandbox` y `loading="lazy"`.
- Subidas: tipo por firma real, ≤ 10 MB, **sin SVG** (riesgo de XSS), nombres regenerados, derivados con Intervention Image, sin ejecución en `storage/`.
- Vista previa: tokens firmados y de corta vida; Draft Mode solo con token válido.
- Revalidación y `not-found`: HMAC y clave de servicio; límites de frecuencia.
- Auditoría de publicaciones, cambios de slug, redirecciones y SEO con el puerto `AuditLog`.

### 6.9 Límites de lo editable

| Editable                                                                                                                                                                                                            | No editable                                                                                               |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Páginas de contenido: portada, "Cómo funciona", "Sobre nosotros", landings, legales (el texto; la versión legal sigue en `TERMS_VERSION`/`PRIVACY_VERSION`)                                                         | Flujos de **reserva, pago, registro, inicio de sesión y paneles**                                         |
| Composición con **bloques de nuestro catálogo cerrado** (Hero, Texto, Imagen, Galería, Cuadrícula/Columnas, Tarjetas, Testimonios, FAQ, CTA, Aliados destacados, Zonas, Ocasiones, Incrustar permitido, Separador…) | **Plantilla del perfil de aliado** (`/[tipo]/[slug]`): sigue en código; solo se editan sus plantillas SEO |
| Estilo mediante **variantes de tokens**: fondo (claro, crema, carbón, dorado), espaciado (escala), ancho de contenedor, alineación, columnas, ocultar en tableta/móvil                                              | CSS libre, colores arbitrarios, tipografías nuevas, JavaScript, HTML crudo                                |
| Animación: selector corto (ninguna, aparecer, deslizar) que activa clases ya compiladas                                                                                                                             | Panel de animación libre por widget (y la cuestión de licencia de GSAP, 5.2)                              |
| SEO por página, redirecciones, medios, globales                                                                                                                                                                     | Estructura del encabezado/pie a nivel de código; rutas reservadas (6.2)                                   |

**Límite técnico clave**: Tailwind se compila en build y **no puede ver clases que vengan de la base de datos**. Los controles de estilo del builder se traducen a **un conjunto finito de clases ya presentes en el código** (mapa `variant → clase`) o a variables CSS en `style` (`--cols`, `--pad`), nunca a cadenas libres. Cualquier otra cosa exige un servicio de generación de CSS en ejecución, que no recomiendo [E].

### 6.10 SEO en Next: metadatos, sitemap y redirecciones con `proxy.ts`

- **`generateMetadata`**: para páginas del builder, de `page.seo`; para aliados, zonas y ocasiones, de `GET /seo/resolve` o de un bloque `seo` añadido a `AllyProfileView` para ahorrar una llamada. `openGraphFor()` y `pageAlternates()` se mantienen como únicos constructores.
- **`sitemap.ts`**: suma `GET /cms/pages/index` (páginas con sus alternativas es/en y `lastmod` real) a las URL actuales de aliados, zonas y ocasiones; se elimina `priority` (Google lo ignora [D]). Etiqueta `cms:sitemap`; si se permanece en `force-dynamic`, se genera en cada solicitud (hoy así funciona).
- **`robots.ts`**: lee `GET /seo/settings` y publica la ubicación del sitemap.
- **Redirecciones**: `proxy.ts` (Node por defecto en Next 16 [D]) mantiene en memoria una instantánea de `GET /cms/redirects/snapshot` con `If-None-Match` cada 60 s. Para cada petición de página busca coincidencia exacta (mapa), por prefijo y, por último, expresiones regulares (lista corta). Si hay coincidencia responde `NextResponse.redirect(url, código)`; para `410` responde `410`. **Degrada con gracia**: si la API no responde, usa la última instantánea o continúa sin redirigir. La documentación advierte que el proxy no debe depender de módulos o globales compartidos con el render [D]; aquí el estado es solo una caché de lectura, y para listas grandes (≥ 1 000) la guía oficial propone un filtro de Bloom [D].
- **404**: la página `not-found` llama (en segundo plano, con `after`) a `POST /cms/not-found`.
- Orden de evaluación documentado: `redirects` de `next.config.ts` → proxy → render [D]. Las URL antiguas con punto (`/post-sitemap.xml`) van en `next.config.ts`.

### 6.11 Plan por fases y esfuerzo [E]

Las duraciones son estimaciones mías para una persona con el stack ya dominado, no mediciones.

| Fase | Contenido                                                                                                                                                         | Esfuerzo estimado |
| ---- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| 0    | Decisiones (PHP, dominio, rol `editor`, alcance del builder); quitar `force-dynamic` del layout; prueba de contrato de rutas reservadas                           | 2–3 días          |
| 1    | API de páginas, versiones y globales; medios (subida, derivados, `MediaPicker`); Puck con 12–15 bloques, renderizado en servidor, publicar/programar/vista previa | 4–6 semanas       |
| 2    | Módulo SEO: `seo_meta`, plantillas, panel de análisis con las 22 comprobaciones SEO y 8 de legibilidad, vistas previas, sitemap/robots, schema                    | 3–4 semanas       |
| 3    | Redirecciones y 404 (con importación de las URL de WordPress)                                                                                                     | 1 semana          |
| 4    | Paneles: `DataTable` y paginación en servidor, tablero con gráficas, calendario del aliado, ajustes                                                               | 4–5 semanas       |
| 5    | Animación (CSS + View Transitions), auditoría de accesibilidad con axe, enlaces internos sugeridos, auditoría HTML                                                | 1–2 semanas       |

---

## 7. Paquetes a instalar

Solo lo recomendado. Las versiones son las verificadas hoy; los de Composer son los que **resuelven con PHP 8.2.12 y Laravel 12**.

### npm (front, raíz del repositorio)

| Paquete                                                                                                         | Versión                    | Tipo                                 | Para qué                                   |
| --------------------------------------------------------------------------------------------------------------- | -------------------------- | ------------------------------------ | ------------------------------------------ |
| `@puckeditor/core`                                                                                              | **0.24.2** (exacta)        | dependencia                          | Builder                                    |
| `@puckeditor/plugin-heading-analyzer`                                                                           | 0.24.2                     | dependencia (opcional)               | Ver estructura de encabezados              |
| `radix-ui`                                                                                                      | 1.8.3                      | dependencia                          | Primitivas                                 |
| `shadcn`                                                                                                        | 4.24.1                     | `npx` / devDependency                | CLI que copia componentes                  |
| `class-variance-authority`, `clsx`, `tailwind-merge`, `tw-animate-css`                                          | 0.7.1, 2.1.1, 3.7.3, 1.4.0 | dependencias                         | Utilidades de shadcn                       |
| `lucide-react`, `sonner`, `cmdk`                                                                                | 1.88.0, 2.0.8, 1.1.1       | dependencias                         | Iconos, avisos, paleta de comandos         |
| `@tanstack/react-table`                                                                                         | 9.3.1                      | dependencia                          | Tablas                                     |
| `@tanstack/react-query`                                                                                         | 5.108.6                    | dependencia (si hace falta)          | Datos de cliente                           |
| `@tanstack/react-virtual`                                                                                       | 3.14.32                    | dependencia                          | Cuadrícula de medios                       |
| `nuqs`                                                                                                          | 2.10.3                     | dependencia                          | Filtros en la URL                          |
| `recharts`                                                                                                      | 3.11.3                     | dependencia                          | Gráficas                                   |
| `fullcalendar`, `@fullcalendar/react`, `temporal-polyfill`                                                      | 7.1.5, 7.1.5, 1.0.9        | dependencias                         | Calendario                                 |
| `react-day-picker`, `date-fns`                                                                                  | 10.0.2, 4.4.0              | dependencias                         | Fechas                                     |
| `react-hook-form`, `@hookform/resolvers`                                                                        | 7.93.0, 7.0.12             | dependencias                         | Formularios (con `zod` 4.6.7 ya instalado) |
| `@dnd-kit/react`                                                                                                | 0.5.3                      | dependencia                          | Reordenar                                  |
| `@tiptap/react`, `@tiptap/starter-kit`, `@tiptap/pm`, `@tiptap/extension-link`, `@tiptap/extension-placeholder` | 3.35.2                     | dependencias                         | Texto enriquecido en paneles               |
| `react-dropzone`                                                                                                | 20.2.1                     | dependencia                          | Subida                                     |
| `stopword`                                                                                                      | 3.1.5                      | dependencia                          | Palabras función (español)                 |
| `sanitize-html`                                                                                                 | 2.18.2                     | dependencia                          | Sanear HTML al renderizar                  |
| `embla-carousel-react`                                                                                          | 8.6.0                      | dependencia (si hay carrusel)        | Bloque de testimonios                      |
| `motion`                                                                                                        | 15.0.1                     | dependencia (solo si CSS no alcanza) | `animate` mini / `inView`                  |
| `schema-dts`                                                                                                    | 2.1.0                      | devDependency                        | Tipos de JSON-LD                           |
| `@axe-core/playwright`, `@playwright/test`, `axe-core`                                                          | 4.14.1, 1.65.2, 4.14.1     | devDependencies                      | Accesibilidad y E2E                        |

No instalar: `next-seo`, `next-sitemap`, `yoastseo`, `@tremor/react`, `gsap`, `lenis` (salvo pedido expreso), `@grapesjs/*`, `@craftjs/*`.

### Composer (`backend/`)

| Paquete                 | Versión (PHP 8.2 + Laravel 12)            | Para qué                                        |
| ----------------------- | ----------------------------------------- | ----------------------------------------------- |
| `intervention/image`    | 3.11.10                                   | Derivados de medios (la 4.x pide PHP 8.3)       |
| `mews/purifier`         | 3.4.4 (con `ezyang/htmlpurifier` v4.19.1) | Sanear el HTML del texto enriquecido (opcional) |
| `spatie/laravel-health` | 1.42.0                                    | Salud operativa (opcional)                      |
| `spatie/laravel-backup` | 9.3.6 (la 10.x pide PHP 8.4)              | Respaldo de BD y `storage/` (opcional)          |

Con PHP 8.4/Laravel 13 las versiones sin tope se vuelven instalables, pero ninguna es necesaria para el CMS.
**No instalar**: Filament, Nova, Orchid, Statamic, Twill, `spatie/laravel-medialibrary`, `spatie/laravel-permission`, `spatie/laravel-activitylog`, `ralphjsmit/laravel-seo`, `artesaos/seotools`, `spatie/laravel-sitemap`, `spatie/laravel-missing-page-redirector`.

---

## 8. Lo que NO pude verificar

**Builder**

- **Builder.io**: si existe una opción real de autoalojamiento y el contenido de su licencia (el campo `license` de `@builder.io/sdk-react` está vacío en npm; el repositorio dice MIT). Los precios publicados discrepan entre fuentes de terceros (24 USD vs 30 USD por usuario).
- **Plasmic**: detalles de autoalojamiento (solo foro y README) y precios (fuentes de terceros).
- **Puck**: valores por breakpoint (no aparecen en los tipos; la documentación no los menciona, pero no es prueba de imposibilidad); accesibilidad del HTML que generan sus componentes de ejemplo; rendimiento del editor con árboles de cientos de bloques; comportamiento en el Node de Plesk; si se puede desactivar la carga de la fuente desde `cdn.puck.run`; seguridad del árbol de dependencias más allá de lo observado (`@puckeditor/cli` sin fijar).
- **GrapesJS**: gestor de símbolos/reutilizables y estado del deshacer (se anotaron como [E]).
- **Craft.js**: soporte real de React 19 en uso (solo el `peerDependencies`).
- **Laravel Nova**: precio y requisitos (repositorio privado; no hay metadatos públicos en Packagist).
- **Lexical**: estrellas e issues (el repositorio se movió y la API devolvió redirección); solo se verificó el paquete.

**SEO**

- **Rank Math**: matriz exacta de funciones gratis/PRO (su página de funciones no cargó; solo hay material comercial).
- **Fernández Huerta**: la definición exacta de `F` (ambigua entre fuentes).
- Detección de voz pasiva en español con una librería permisiva (no encontré una); el stemmer español de `natural`.
- Tamaño y familia de fuente exactos con los que Google calcula el ancho del título en píxeles; límites de caracteres por red social para las vistas previas.
- Las ideas de "sala limpia" son recomendación mía: **no es asesoría legal**; la interpretación de la GPL para JavaScript servido al navegador debe confirmarla un abogado.
- Detalle del retiro del rich result de FAQ: lo leí en la nota de la documentación de Google y en prensa especializada; no leí el comunicado oficial completo.
- Que las reseñas sobre `Service` produzcan resultado enriquecido: la documentación de Google no lista `Service`/`Person` entre los tipos elegibles; no hice una prueba con la herramienta de resultados enriquecidos.

**Paneles y UI**

- **Schedule-X**: qué funciones son de pago (su página de precios no existe en la URL consultada).
- **FullCalendar 7**: mapa completo de funciones premium del v7 (la página de precios cita Timeline y vistas de recursos como premium; el v7 reorganizó los paquetes).
- **Base UI con shadcn**: la página de Tailwind v4 de shadcn no lo aclara.
- **Tremor Raw / bloques**: licencia y estado.
- **`TailAdmin free`**: estrellas e issues (no consulté), y las diferencias con la versión de pago.
- Autenticación y estado global de las plantillas semilla (no las audité).
- Filament: que una tabla no pueda leer de un arreglo o API; la documentación que leí dice que usa Eloquent, pero no es una prueba de que no exista una API alterna.

**Animación y rendimiento**

- Soporte por navegador y versión de `animation-timeline` (MDN indica Baseline 2026 desde octubre de 2026; no leí su tabla).
- Los tamaños de bundle se midieron con esbuild, no con Turbopack ni con la configuración final de Next; React cuenta aparte.
- **No construí un prototipo**: no hay medición de LCP/INP/CLS ni auditoría con Lighthouse de páginas generadas con Puck. Es el primer experimento de la fase 1.

**Infraestructura**

- Que el sitio de la API de Plesk pueda correr PHP 8.4 y tenga `ext-intl`; que el Node de Plesk ejecute `next start` con el proxy descrito.
- Estrellas e issues de GitHub corresponden a la API sin autenticar del 2026-12-07; `open_issues_count` incluye _pull requests_.

---

## 9. Fuentes

**Registros y APIs consultadas hoy**

- npm (`npm view`): <https://www.npmjs.com/package/@puckeditor/core>, `@measured/puck`, `grapesjs`, `@grapesjs/react`, `@craftjs/core`, `@builder.io/sdk-react`, `@plasmicapp/loader-nextjs`, `payload`, `tinacms`, `@storyblok/react`, `sanity`, `next-sanity`, `webstudio`, `yoastseo`, `next-seo`, `schema-dts`, `next-sitemap`, `stopword`, `motion`, `gsap`, `lenis`, `shadcn`, `radix-ui`, `@tanstack/react-table`, `recharts`, `fullcalendar`, `@fullcalendar/react`, `@schedule-x/calendar`, `react-hook-form`, `@hookform/resolvers`, `@dnd-kit/react`, `@tiptap/react`, `react-dropzone`, `axe-core` (todas bajo `https://www.npmjs.com/package/<nombre>`).
- Packagist: <https://packagist.org/packages/spatie/laravel-sitemap>, <https://packagist.org/packages/spatie/laravel-medialibrary>, <https://packagist.org/packages/ralphjsmit/laravel-seo>, <https://packagist.org/packages/artesaos/seotools>, <https://packagist.org/packages/filament/filament>, <https://packagist.org/packages/z3d0x/filament-fabricator>, <https://packagist.org/packages/statamic/cms>, <https://packagist.org/packages/area17/twill>, <https://packagist.org/packages/wintercms/winter>, <https://packagist.org/packages/october/october>, <https://packagist.org/packages/orchid/platform>, <https://packagist.org/packages/intervention/image>, <https://packagist.org/packages/laravel/framework>.
- GitHub (API): <https://github.com/puckeditor/puck>, <https://github.com/GrapesJS/grapesjs>, <https://github.com/prevwong/craft.js>, <https://github.com/BuilderIO/builder>, <https://github.com/plasmicapp/plasmic>, <https://github.com/webstudio-is/webstudio>, <https://github.com/payloadcms/payload>, <https://github.com/tinacms/tinacms>, <https://github.com/shadcn-ui/ui>, <https://github.com/arhamkhnz/next-shadcn-admin-dashboard>, <https://github.com/Kiranism/next-shadcn-dashboard-starter>, <https://github.com/satnaing/shadcn-admin>, <https://github.com/TailAdmin/free-nextjs-admin-dashboard>, <https://github.com/tremorlabs/tremor-npm>, <https://github.com/filamentphp/filament>, <https://github.com/z3d0x/filament-fabricator>, <https://github.com/statamic/cms>, <https://github.com/area17/twill>, <https://github.com/Yoast/wordpress-seo>, <https://github.com/clauderic/dnd-kit>.
- Código leído: README, `package.json`, CHANGELOG y tipos de `@puckeditor/core` 0.24.2 (descargado a una carpeta temporal); `packages/yoastseo/README.md`, `package.json`, `LICENSE` y `src/scoring/assessments/scoringDocumentation/*.md`: <https://github.com/Yoast/wordpress-seo/tree/trunk/packages/yoastseo>; README de GrapesJS, Plasmic, Webstudio, Builder, Tina, Fabricator y Twill (rama principal de cada repositorio).
- Texto de licencias: <https://raw.githubusercontent.com/github/choosealicense.com/gh-pages/_licenses/gpl-3.0.txt> y `agpl-3.0.txt`.

**Documentación oficial**

- Puck: <https://puckeditor.com/docs/integrating-puck/server-components>, <https://puckeditor.com/docs/integrating-puck/viewports>, <https://puckeditor.com/docs/api-reference/permissions>, <https://puckeditor.com/docs/editor/data-and-rendering/external-data-sources.md>, <https://puckeditor.com/docs/editor/customize/localization.md>, <https://puckeditor.com/llms.txt>, <https://puckeditor.com/pricing>, <https://puckeditor.com/blog/puck-021>.
- GrapesJS: <https://grapesjs.com/docs/modules/Storage.html>.
- Payload: <https://payloadcms.com/docs/database/overview>, <https://payloadcms.com/docs/live-preview/overview>, <https://payloadcms.com/docs/versions/drafts>.
- Statamic: <https://statamic.com/pricing>. Storyblok: <https://www.storyblok.com/pricing>. Sanity: <https://www.sanity.io/docs/visual-editing/introduction-to-visual-editing>. Builder.io: <https://www.builder.io/pricing>. Plasmic: <https://www.plasmic.app/pricing>, <https://forum.plasmic.app/t/is-plasmic-studio-open-source-and-can-i-self-host/11224>.
- Yoast: <https://yoast.com/features/>. Rank Math: <https://rankmath.com/pricing/>.
- Google Search Central: <https://developers.google.com/search/docs/appearance/structured-data/faqpage>, <https://developers.google.com/search/docs/appearance/structured-data/review-snippet>, <https://developers.google.com/search/docs/appearance/structured-data/local-business>, <https://developers.google.com/search/docs/appearance/structured-data/breadcrumb>, <https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap>, <https://developers.google.com/search/docs/appearance/title-link>, <https://searchengineland.com/google-to-no-longer-support-faq-rich-results-476957>, <https://www.seroundtable.com/google-drops-faq-rich-results-41298.html>.
- PHP: <https://www.php.net/supported-versions.php>. Laravel: <https://laravel.com/docs/12.x/releases>.
- Next.js 16.5 (incluida en el repositorio): `node_modules/next/dist/docs/app/api-reference/file-conventions/proxy.md`, `…/guides/redirecting.md`, `…/api-reference/functions/revalidateTag.md`, `…/guides/caching-without-cache-components.md`, `…/api-reference/functions/generate-metadata.md`, `…/api-reference/config/next-config-js/htmlLimitedBots.md`, `…/guides/draft-mode.md`, `…/guides/json-ld.md`, `…/guides/view-transitions.md`.
- shadcn/ui: <https://ui.shadcn.com/docs/tailwind-v4>. FullCalendar: <https://fullcalendar.io/pricing>. Tiptap: <https://tiptap.dev/pricing>. Filament: <https://filamentphp.com/docs/5.x/tables/overview>. GSAP: <https://gsap.com/standard-license/>.
- Web: <https://web.dev/articles/vitals>, <https://developer.mozilla.org/en-US/docs/Web/CSS/animation-timeline>, <https://react.dev/reference/react/ViewTransition>, caniuse (`data.json`, 2026-12-07): <https://github.com/Fyrd/caniuse>.
- Legibilidad en español: Szigriszt-Pazos e INFLESZ (Barrio-Cantalejo y cols., 2008): <https://recyt.fecyt.es/index.php/ASSN/article/view/1953>; Fernández Huerta: <https://listserv.linguistlist.org/pipermail/linguist/2011-June/053303.html>.

**Pruebas propias (reproducibles, carpetas temporales fuera del repositorio)**

- `composer require <paquete> --dry-run -W` con `config.platform.php = 8.2.12` y `laravel/framework ^12.0` para 25 paquetes (resolvió Laravel v12.75.0).
- Enrutamiento de Next 16.5.0: `[locale]/[type]/[slug]` + `[locale]/[...path]` + `[locale]/allies`, `next build --webpack` y `next start`, con `curl` a siete rutas (tabla 6.2).
- Mediciones de bundle con esbuild de `motion` 15.0.1, `gsap` 3.15.1, `lenis` 1.3.30, `react-dom` 19.3.1 y `@puckeditor/core` 0.24.2.
