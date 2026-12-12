# Pruebas de punta a punta, accesibilidad y Lighthouse (F6)

Pruebas de interfaz con **Playwright** sobre el front **compilado** (`next build` + `next start`) y una **API de Laravel propia de
E2E** con una base que se rehace en cada corrida. No usan la base `chefconnect`, ni la API (8000) ni el front (3000) de desarrollo:
pueden correr mientras desarrollas.

```powershell
npm run e2e            # todo: rehace la base, levanta API y front de E2E, corre escritorio y móvil, los apaga al final
npm run e2e:report     # abre el último reporte HTML (.e2e/report)
npm run lighthouse     # presupuestos de Lighthouse (mismo arranque); reportes HTML en .e2e/lighthouse/
```

`npm run check` **no** corre las E2E (Vitest excluye `e2e/`).

**168 pruebas** por corrida (4 de `setup` + 82 por proyecto, escritorio y móvil): 50 de humo público, 104 de axe, 6 de paneles, 2
recorridos completos y 2 de reclamación (hoy se saltan). Tardan ≈ 9 min en esta máquina: ≈ 1 min en rehacer la base y levantar la
API, 0,5–2,5 min en `next build` y ≈ 6 min de pruebas (3 trabajadores; el servidor de PHP atiende una petición a la vez).

## Requisitos

- PHP 8.2 y MariaDB/MySQL de desarrollo (XAMPP) con `backend/vendor` instalado. La base **`chefconnect_test_e2e`** debe existir
  (el usuario `chefconnect` tiene permiso sobre `chefconnect_test*`).
- **Google Chrome instalado**: Playwright usa `channel: 'chrome'` y Lighthouse el mismo Chrome. No se descarga ningún navegador.
- Puertos **8001** y **3100** libres (el arranque se niega a reutilizar un servidor que no levantó él).
- No correr otro `next build`/`next start` del proyecto a la vez: las E2E compilan en `.next` (la carpeta de `next build`;
  `next dev` usa `.next/dev` y no se ve afectado).

## Cómo se arma el entorno (`e2e/stack/stack.ts`)

Lo hace el `globalSetup` de Playwright (`e2e/global-setup.ts`) y lo deshace al terminar, aunque fallen pruebas:

1. **Verificación de la base**: `php artisan config:show` debe decir `chefconnect_test_e2e`; si Laravel apuntara a otra base (por
   ejemplo con `config:cache`), se detiene sin tocar nada.
2. **Base desde cero**: `php artisan migrate:fresh --seed` y `php artisan db:seed --class=DemoDataSeeder` (cuentas, cuatro aliados
   publicados con fotos, reseñas). Así las pruebas no dependen de corridas anteriores ni de su orden.
3. **API de E2E** en `127.0.0.1:8001`: `php -d zend_extension=opcache -d opcache.enable=1 -S 127.0.0.1:8001 -t backend/public
backend/server-dev.php`, con variables del proceso que mandan sobre `backend/.env`:
   - `DB_DATABASE=chefconnect_test_e2e`, `APP_URL=http://127.0.0.1:8001`, `FRONTEND_URL=https://localhost:3100`.
   - `APP_ENV=local`, `DEV_TOOLS=true`, `PAYMENTS_DRIVER=simulated`, `MAIL_MAILER=outbox`: existen `/api/v1/dev/checkout/{folio}/pay` y
     la bandeja de correos.
   - `CACHE_STORE=array`: la caché de archivos se comparte con la API de desarrollo (mismo `storage/`); en memoria queda aislada.
     Efecto secundario: el límite de intentos (`throttle`) no persiste entre peticiones. Todas las llamadas llegan desde el
     servidor de Next (una sola IP), así que con el límite real la suite se frenaría sola; el límite lo cubren las pruebas de PHP.
   - `LOG_CHANNEL=stderr`: la bitácora va a `.e2e/logs/api.log`, no a la de desarrollo.
   - La cola sigue en `database`, sin worker: los correos y avisos quedan encolados en la base de E2E.
4. **Contenido que los seeders no traen**, creado por la API como lo haría la cuenta de edición: la página del CMS
   `/es/quienes-somos` (crear → borrador → publicar; `e2e/stack/content.ts`).
5. **Front**: `next build` y `next start -p 3100` con `API_URL=http://127.0.0.1:8001` y `APP_URL=https://localhost:3100` en el
   entorno del proceso; los secretos (`REVALIDATE_SECRET`, `INTERNAL_API_KEY`) los lee Next de `.env.local`, que no se toca. La
   configuración de producción exige `APP_URL` https; el navegador entra por http://localhost, que Chrome trata como contexto
   seguro (las cookies `secure` de la sesión funcionan). Antes de arrancar se borra la caché de datos de Next
   (`.next/cache/fetch-cache`): sus llaves no incluyen la URL de la API.
6. Al terminar se apagan los dos servidores (árbol de procesos completo) y se vuelve a borrar la caché de datos.

Bitácoras en `.e2e/logs/` (`api.log`, `build.log`, `front.log`). Todo `.e2e/` está ignorado por git.

Para escribir pruebas más rápido (no reproducible): `E2E_SKIP_BUILD=1` reutiliza la compilación de `.next`, y `E2E_REUSE=1` usa
una API y un front de E2E que ya estén encendidos sin rehacer la base. Un solo archivo o proyecto:
`npx playwright test e2e/booking-flow.spec.ts --project=desktop`.

En producción no existen las páginas `/dev/*` del front: el pago simulado se hace llamando directo a la API de E2E (`request` de
Playwright) y el resultado se verifica en la interfaz.

## Qué cubren

Dos proyectos: **escritorio** (Chrome, 1440×900) y **móvil** (Pixel 7). Antes corre `setup`, que inicia sesión una vez por rol
(administración, edición, aliada Mariana y comensal de demostración) y guarda las sesiones en `.e2e/auth/`.

| Archivo                      | Qué prueba                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| ---------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `public-smoke.spec.ts`       | Humo del sitio público en es y en: portada, catálogo, perfil, cómo funciona, garantía, verificación, FAQ, una zona, una ocasión, login, registro y la página del CMS `/es/quienes-somos`. HTTP 200, `h1` visible, `<title>` propio (no el genérico) y distinto entre páginas, `lang` correcto y **cero errores de consola**.                                                                                                                                                             |
| `a11y.spec.ts`               | **axe** con las reglas WCAG 2.0/2.1/2.2 A y AA en esas páginas, en las 15 pantallas del menú de administración, las 10 del aliado y las de edición de contenido (incluido el editor visual). Falla ante violaciones `serious` o `critical`; las menores quedan adjuntas al reporte.                                                                                                                                                                                                      |
| `panels-smoke.spec.ts`       | Cada rol encuentra en su menú (barra lateral, o el cajón «Más» en móvil) exactamente sus pantallas y cada una abre sin errores de consola. El menú esperado sale de `src/components/panel/nav-config.ts`. La cuenta de edición ve solo Contenido, Medios y SEO y abre el editor visual de una página.                                                                                                                                                                                    |
| `booking-flow.spec.ts`       | **Recorrido completo** con dos personas: registro de un comensal nuevo → solicitud a Mariana (paquete, fecha válida según `GET /allies/{id}/availability`, alergia grave con consentimiento) → Mariana intenta aceptar sin confirmar las alergias (el navegador lo impide; con la validación del navegador desactivada, la API responde `allergies_not_confirmed` y se ve el aviso) → confirma y acepta → pago simulado por la API → el comensal ve «Confirmada» → check-in (ver abajo). |
| `claims.spec.ts`             | Reclamación con evidencia (foto) desde el detalle de la reserva. Se **salta** si los datos de demostración no tienen una reserva pagada dentro de la ventana de reclamación (hoy no la tienen; ver «Fuera de alcance»).                                                                                                                                                                                                                                                                  |
| `lighthouse/budgets.spec.ts` | Solo con `npm run lighthouse` (configuración propia, `playwright.lighthouse.config.ts`).                                                                                                                                                                                                                                                                                                                                                                                                 |

**Check-in**: una reserva nueva empieza como mínimo 48 h después y «Voy en camino» se abre 4 h antes del inicio, así que el check-in
del día no cabe en la prueba. Se comprueba lo que sí se puede: Mariana confirma su asistencia, el botón «Voy en camino» no se ofrece
(se ve «Disponible desde el…») y la API rechaza ese paso con `check_in_window_closed`.

Cada proyecto reserva en una semana distinta para que las dos reservas de la corrida no se empalmen.

### Cómo mide axe

- Antes de auditar se recorre la página de arriba abajo y se espera a que terminen las transiciones (`settle` en
  `e2e/support/a11y.ts`): la capa de movimiento revela cada sección al entrar en vista y, sin esto, axe mediría el contraste de un
  cuadro a medio animar (por ejemplo las palabras de una «Declaración», que arrancan al 18 % de opacidad).
- **Exclusiones** (solo en el editor visual, con su motivo en el reporte): tres defectos de **Puck 0.24.2** que no se corrigen sin
  parchar la librería: el selector de zoom de la vista previa no tiene etiqueta (`select-name`); su indicador de carga es un
  `span` con `aria-label` y sin rol (`aria-prohibited-attr`); y los envoltorios arrastrables del lienzo contienen los enlaces y
  botones de cada bloque (`nested-interactive`; el contenido del lienzo se audita en su URL pública). No son falsos positivos:
  conviene reportarlos a Puck y revisarlos al actualizarlo. No se desactivó ninguna regla.

### Lo que encontraron y se corrigió (2026-12-08)

| Hallazgo (axe / Lighthouse)                                                                                                       | Corrección                                                                                                                                       |
| --------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| Selector de idioma: se ve «ES» y su nombre era «Español» (`label-content-name-mismatch`, WCAG 2.5.3), en todo el sitio y paneles  | `aria-label` «ES · Español» (`language-switcher.tsx`)                                                                                            |
| Menú de cuenta del panel: se ven las iniciales y el nombre era «Mi cuenta» (mismo criterio)                                       | «AC · Mi cuenta» (`panel-shell.tsx`)                                                                                                             |
| Botón de búsqueda del panel sin nombre en móvil (el texto estaba `hidden`; `button-name`, crítico)                                | El texto queda `sr-only` en móvil (`panel-shell.tsx`)                                                                                            |
| Gráfica del resumen de administración: SVG enfocable dentro de un contenedor `aria-hidden` (`aria-hidden-focus`)                  | `accessibilityLayer={false}` (la tabla equivalente para lectores ya existía; `trend-chart.tsx`)                                                  |
| Iconos «Con reseña» / «Reclamación abierta» de Reservas: `span` con `aria-label` sin rol (`aria-prohibited-attr`)                 | `role="img"` (`admin/bookings/page.tsx`)                                                                                                         |
| Insignia de aviso sobre crema en 4.44:1 (Correos, Calendario)                                                                     | `--color-warning` #9a5b14 → #93560f (4.78:1 sobre crema; `globals.css`)                                                                          |
| Calendario: días de otro mes en 3.7:1; botón «Hoy» con nombre «Este mes»; texto de eventos confirmados negro sobre negro (1.28:1) | `--fc-classic-faint-foreground` #736d63, `todayHint` traducido y el texto interior del evento hereda su color (`panel.css`, `ally-calendar.tsx`) |
| Tarjetas de aliado: la zona en dorado al 80 % de opacidad, 3.36:1 sobre crema                                                     | Tono atenuado de la sección (`ally-card.tsx`)                                                                                                    |
| Editor visual: insignia «Publicada» verde sobre la barra negra (3:1), iframe del lienzo sin título, texto tenue de Puck en 4.35:1 | Colores de estado «sobre oscuro», `title` del iframe y `--puck-color-text-muted` más oscuro (`page-editor.tsx`, `editor.css`)                    |
| Lighthouse: la imagen del LCP (héroe, retrato, héroe del CMS) se pedía con prioridad baja (`preload` de next/image)               | `loading="eager"` + `fetchPriority="high"` (`hero.tsx`, `photo.tsx`)                                                                             |
| Lighthouse: cada página pública mandaba al navegador **todos** los textos, también los de paneles, editor y SEO (≈ 120 KB)        | El diseño raíz manda solo los del sitio; `/admin` y `/ally` los completan con `PanelIntlProvider`. HTML de la portada: 88 → 58 KB comprimido     |

## Lighthouse con presupuestos

`npm run lighthouse` levanta el mismo entorno y audita, con la configuración por omisión de Lighthouse (**móvil, limitación
simulada**: 4G lenta y CPU ×4), la portada, el catálogo, el perfil de Mariana y la página del CMS. Cada página se audita en su
propio proceso de Node con un Chrome sin cabeza (`e2e/lighthouse/audit.mjs`): una corrida de calentamiento que se descarta (el
optimizador de imágenes de `next start` genera cada tamaño la primera vez, ≈ 2 s por imagen) y la **mediana de 3** corridas.
Reportes en `.e2e/lighthouse/<página>.html` y resumen en `summary.json` (con el TTFB, el HTML comprimido y el índice de CPU que
midió Lighthouse). Falla si se rompe cualquier presupuesto (los revisa todos y los reporta juntos):

| Medida                | Presupuesto |
| --------------------- | ----------- |
| Rendimiento           | ≥ 80        |
| Accesibilidad         | ≥ 95        |
| Buenas prácticas      | ≥ 90        |
| SEO                   | ≥ 95        |
| LCP                   | ≤ 2,5 s     |
| CLS                   | ≤ 0,1       |
| TBT                   | ≤ 300 ms    |
| JavaScript comprimido | ≤ 250 KB    |

- Se omite solo la auditoría `canonical` de Lighthouse: el front de E2E se sirve por http://localhost:3100 pero su `APP_URL` es
  https (producción lo exige), así que la canónica nunca coincide con la URL medida. En su lugar la prueba comprueba que la canónica
  de cada página sea `APP_URL` + la ruta.
- Lighthouse va fijo en la versión 12 (`^12.8.2`): la 13 exige Node ≥ 22.19 y el proyecto admite desde 22.12.

### Resultados (2026-12-08, mediana de 3)

| Página           | Rend. | Acces. | B. prácticas | SEO | LCP     | CLS | TBT   | JS     | TTFB   | HTML  | CPU¹ |
| ---------------- | ----- | ------ | ------------ | --- | ------- | --- | ----- | ------ | ------ | ----- | ---- |
| Portada          | 76 ✗  | 97     | 100          | 100 | 2,8 s ✗ | 0   | 793 ✗ | 175 KB | 858 ms | 58 KB | 1293 |
| Catálogo         | 84    | 98     | 100          | 100 | 3,6 s ✗ | 0   | 278   | 175 KB | 488 ms | 39 KB | 1190 |
| Perfil (Mariana) | 76 ✗  | 100    | 100          | 100 | 3,9 s ✗ | 0   | 454 ✗ | 178 KB | 722 ms | 48 KB | 1576 |
| Página del CMS   | 88    | 100    | 100          | 100 | 3,5 s ✗ | 0   | 189   | 175 KB | 183 ms | 40 KB | 1470 |

¹ Índice de CPU que midió Lighthouse (`benchmarkIndex`). Con la máquina libre da ≈ 3 400; con el servidor de desarrollo, el de
E2E y otro trabajo a la vez bajó a 1 200–1 600, y como la limitación simulada multiplica el tiempo de CPU observado, el TBT y la
parte de CPU del LCP salen hasta el doble. En una corrida suelta con la CPU libre (índice ≈ 3 000, antes de estos cambios) la
portada dio TBT 83 ms y rendimiento 88; el mismo HTML con la CPU ocupada, TBT 700 ms y rendimiento 66.

Accesibilidad, buenas prácticas, SEO, CLS y JavaScript cumplen en las cuatro. **No se ajustó ningún presupuesto.** Lo que no cumple
(LCP en las cuatro; TBT y rendimiento en portada y perfil) y por qué:

- **TTFB del entorno de E2E**: el servidor de PHP de desarrollo atiende una petición a la vez, así que las llamadas del servidor de
  Next a la API van en fila (la portada hace 7: `meta`, zonas, ajustes SEO, catálogo y tres perfiles). En producción (PHP-FPM) van
  en paralelo; aquí se llevan 0,5–0,9 s del LCP.
- **Perfil**: el retrato (98 KB) y las cuatro fotos de la galería (715 KB) llegan de la API en su tamaño original, sin variantes
  para móvil (las fotos de aliados no pasan por el optimizador: `unoptimized`), y compiten por la red con la imagen del LCP. Hace
  falta generar derivados en la API, como ya hace la biblioteca de medios del CMS.
- **CPU (TBT y «render delay» del LCP)**: la hidratación de React/Next (≈ 70 KB comprimidos del marco) y la carga del árbol RSC en
  línea. Bajar el HTML (88 → 58 KB en la portada) ya ayudó; lo siguiente sería revisar qué componentes de cliente necesita cada
  página pública.
- Se sirve por HTTP/1.1 sin CDN (`next start` en local); en producción, detrás del proxy de Plesk con HTTP/2, la red simulada pesa
  menos.

### Otros hallazgos (sin corregir aquí)

- **Límite de intentos de la API por IP**: el navegador nunca habla con la API; todas las peticiones llegan desde el servidor de
  Next, con su IP. En producción, los visitantes anónimos compartirían un solo cupo de `throttle:api` (300/min) y todos los inicios
  de sesión el de `throttle:auth` (20/min por IP). Hace falta que el front reenvíe la IP del visitante (`X-Forwarded-For`) y que la
  API confíe solo en el proxy del front (`TrustProxies`). En E2E se evita con `CACHE_STORE=array`.
- **Llamadas repetidas a la API**: el perfil pide `catalog/allies/{tipo}/{slug}` dos veces por visita (metadatos y página: el
  cliente de la API no memoriza por petición), y la portada pide el perfil completo de cada uno de los tres destacados después del
  listado (dos viajes en serie). Con el servidor de PHP de E2E cada llamada suma ≈ 0,1 s al TTFB.

## Fuera de alcance (y por qué)

- **Reclamación con evidencia**: exige una reserva pagada cuyo servicio ya empezó (y hasta 24 h después de terminar). Los datos de
  demostración solo traen reservas liquidadas de hace 45 días o más, y no se puede adelantar el reloj de la API desde el navegador.
  La prueba queda escrita y se salta con su razón; la cubren las pruebas de integración de la API.
- **Check-in completo** («Voy en camino» → «Inicié» → «Terminé»), por la misma razón (ventana de 4 h antes del inicio).
- **Correos**: quedan encolados sin worker; su contenido lo cubren las pruebas de la API.
- La lista **«Antes de abrir al público»** de [DEPLOY-PLESK.md](DEPLOY-PLESK.md) necesita el servidor real (PHP-FPM, Mercado Pago de
  prueba, correo real, respaldos): estas pruebas no la sustituyen.
