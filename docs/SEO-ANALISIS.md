# Módulo SEO — análisis, metadatos y redirecciones (F3)

Módulo propio al estilo de los plugins SEO de WordPress, **sin código ni listas de `yoastseo`** (GPL‑3.0, ver
[research/03 §3.3](research/03-builder-cms-seo-oss.md)): las comprobaciones, umbrales, listas de palabras y textos se escribieron
para este proyecto. Contrato con la API: [API-CMS.md](API-CMS.md) §1.3, §2, §5 y §6.

## 1. Dónde vive

| Capa                        | Archivos                                                                                                                                                                                                                                     |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dominio (puro, con pruebas) | `src/domain/seo/analysis/` (motor), `templates.ts` (variables), `pixel-width.ts` (ancho Arial), `redirects.ts` (normalización y coincidencia, igual que la API), `redirect-csv.ts` (vista previa de importación), `excerpt.ts`               |
| Aplicación                  | `src/application/ports/seo.ts` (`SeoGateway`), `read-models/seo-admin.ts`                                                                                                                                                                    |
| Infraestructura             | `src/infrastructure/api/seo/api-seo-gateway.ts` (HTTP), `redirect-snapshot.ts` (instantánea del proxy)                                                                                                                                       |
| Web                         | `src/web/seo/` (metadatos, JSON-LD, robots/llms, sitemap, acciones), `src/components/seo/` (panel, editor, vistas previas, pantallas del panel), `src/app/[locale]/admin/seo/**`, `src/proxy.ts`, `src/app/{sitemap.ts,robots.txt,llms.txt}` |

Si la API no responde al resolver los metadatos, lo público cae a los metadatos escritos en código (y un JSON-LD equivalente) y
el proxy sigue con la última copia de redirecciones que tenga.

## 2. Motor de análisis

`analyzeDocument(doc, context)` (páginas del builder) y `analyzeMetadata(doc, context)` (aliados, zonas, ocasiones y listado). Cada
resultado es `{ id, rating, score 0–9, variant, params }` —nunca texto—; el mensaje está en `messages/{es,en}/seo.json` →
`seo.analysis.checks.<id>.<variant>`. Puntaje de grupo = Σ puntajes ÷ (aplicables × 9) × 100; verde ≥ 70, naranja ≥ 45. Las que no
aplican (sin frase clave, sin imágenes, sin dato de la API…) devuelven `null` y no cuentan.

Normalización: minúsculas y sin tildes **solo para comparar** (la ñ se conserva), plurales simples tolerados (`postres`~`postre`,
`ciudades`~`ciudad`, `luces`~`luz`, `dinners`~`dinner`, `parties`~`party`), palabras vacías de `stopword` (es ampliada con lista
propia, en). Una frase clave entre comillas exige la frase exacta.

### 2.1 Las 22 comprobaciones SEO

| #   | id                           | Bien                                                | Mejorable                                                    | Problema                                   |
| --- | ---------------------------- | --------------------------------------------------- | ------------------------------------------------------------ | ------------------------------------------ |
| 1   | `keyphraseLength`            | 1–4 palabras de contenido                           | 5–8                                                          | > 8 o sin frase clave                      |
| 2   | `keyphraseInTitle`           | frase exacta al inicio (solo palabras vacías antes) | frase no al inicio, o palabras sueltas                       | ausente o sin título                       |
| 3   | `keyphraseInMetaDescription` | 1–2 apariciones                                     | > 2                                                          | 0 o sin descripción                        |
| 4   | `keyphraseInSlug`            | frases de 1–2 palabras: todas; más largas: > ½      | algunas                                                      | ninguna (no aplica en la portada)          |
| 5   | `keyphraseInIntroduction`    | en una oración del primer párrafo                   | en el párrafo, repartida                                     | ausente                                    |
| 6   | `keyphraseInH1`              | todas las palabras en un H1                         | parcial                                                      | ninguna (sin H1: no aplica)                |
| 7   | `keyphraseInSubheadings`     | 30–75 % de H2/H3 (o 1–2 subtítulos con ≥ 1)         | < 30 % o > 75 %                                              | ninguno                                    |
| 8   | `keyphraseDensity`           | 0.5–3 % (50–99 palabras: 1–2 veces)                 | < 0.5 % o 3–4 %                                              | 0 apariciones o > 4 %                      |
| 9   | `keyphraseInImageAlt`        | ≥ 1 `alt` con el tema                               | —                                                            | ninguno, o un `alt` con la frase ≥ 3 veces |
| 10  | `keyphraseUsedBefore`        | no usada (API `keyphrase/check`)                    | 1 vez                                                        | > 1                                        |
| 11  | `relatedKeyphrases`          | todas aparecen                                      | algunas                                                      | ninguna                                    |
| 12  | `textLength`                 | ≥ 300 palabras (piedra angular ≥ 900)               | 250–299 (pilar 300–899)                                      | menos                                      |
| 13  | `singleH1`                   | exactamente un H1                                   | —                                                            | cero o varios                              |
| 14  | `imagesPresent`              | ≥ 1                                                 | —                                                            | ninguna                                    |
| 15  | `imageAltAttributes`         | todas con `alt`                                     | `alt` vacío, genérico («imagen de…»), < 5 o > 200 caracteres | nombre de archivo (`IMG_1234`, `foto.jpg`) |
| 16  | `internalLinks`              | ≥ 1 seguido (pilar ≥ 3)                             | solo `nofollow`, pilar < 3                                   | ninguno                                    |
| 17  | `outboundLinks`              | ≥ 1 seguido                                         | ninguno o todos `nofollow`                                   | —                                          |
| 18  | `titleWidth`                 | 300–600 px (Arial 20 px)                            | < 300 px                                                     | > 600 px o vacío                           |
| 19  | `metaDescriptionLength`      | 120–156 caracteres                                  | más corta o más larga                                        | vacía                                      |
| 20  | `slugQuality`                | corta, sin palabras vacías                          | > 75 caracteres, > 6 palabras o con palabras vacías          | —                                          |
| 21  | `titleUnique`                | sin repetidos (auditoría de la API)                 | —                                                            | repetido                                   |
| 22  | `indexability`               | indexable y canonical propio                        | canonical a otra URL                                         | `noindex`                                  |

Metadatos de entidades (`analyzeMetadata`): 1, 2, 3, 4, 10, 18, 19, 21 y 22.

### 2.2 Las 8 comprobaciones de legibilidad

| #   | id                       | Bien                                                     | Mejorable          | Problema                                            |
| --- | ------------------------ | -------------------------------------------------------- | ------------------ | --------------------------------------------------- |
| 1   | `readingEase`            | es: INFLESZ (Szigriszt-Pazos) ≥ 55 · en: Flesch ≥ 60     | 40–55 · 50–60      | < 40 · < 50 (con < 50 palabras: «falta texto»)      |
| 2   | `sentenceLength`         | ≤ 25 % de oraciones largas (> 25 palabras es, > 20 en)   | 25–30 %            | > 30 %                                              |
| 3   | `paragraphLength`        | ≤ 150 palabras                                           | 150–200            | > 200                                               |
| 4   | `subheadingDistribution` | ≤ 300 palabras o secciones ≤ 300                         | sección de 300–350 | > 300 palabras sin subtítulos o sección > 350       |
| 5   | `transitionWords`        | ≥ 30 % de oraciones con conector (textos > 200 palabras) | 20–30 %            | < 20 %                                              |
| 6   | `passiveVoice`           | ≤ 10 % (es: «ser» + participio; en: «be» + participio)   | 10–15 %            | > 15 %                                              |
| 7   | `consecutiveSentences`   | ningún grupo                                             | —                  | ≥ 3 oraciones seguidas con la misma palabra inicial |
| 8   | `sentenceVariety`        | variación (desv. est. ÷ media) ≥ 35 %                    | 20–35 %            | < 20 % (≥ 5 oraciones)                              |

Sílabas: reglas propias del español (diptongos, triptongos, hiatos, tildes, «h» intercalada, «y» final) con un banco de más de cien
palabras en las pruebas; inglés con una heurística de grupos vocálicos. Las fórmulas de legibilidad son aproximadas por naturaleza.

## 3. Integración pública

- **Metadatos**: `entitySeoMetadata` (zonas, ocasiones, listado y perfil de aliado) lee `GET /seo/resolve`; si falla, el metadato en
  código. `seoMetadata` agrega `x-default`, OG con `alternateLocale` e imagen de la marca si no hay otra. Verificación de buscadores en el
  `<head>` desde los ajustes (`google`, `bing` → `msvalidate.01`…).
- **JSON-LD**: `SeoJsonLd` arma un `@graph` (página según `schema.type`, `WebSite`, `Organization` de los ajustes, `BreadcrumbList`) y mezcla
  `schema.overrides`. Zonas y listado agregan un `ItemList` con los aliados visibles.
- **Redirecciones** (`src/proxy.ts`): instantánea en memoria (45 s, `If-None-Match`/304, nunca espera > 300 ms, conserva la última buena
  ante errores y reintenta a los 10 s), solo `GET`/`HEAD`, ruta decodificada y normalizada como la API, orden exactas → prefijos →
  expresiones, `preserveQuery`, 410/451 con su código. No se aplican a `/admin`, `/ally`, `/api` ni a archivos con punto (el `matcher`
  del proxy los excluye: las URL antiguas con extensión, como `/post-sitemap.xml`, van en `next.config.ts`).
- **404**: `reportNotFound` envía `POST /cms/not-found` con `after()` (1.5 s máx.). Lo llaman la ruta comodín del builder y las
  zonas/ocasiones inexistentes.
- **Sitemap**: páginas en código + `GET /cms/pages/index` (con hreflang solo entre traducciones publicadas y `lastmod` real) +
  `GET /seo/index` (aliados publicados, zonas, ocasiones y el listado, con rutas y, por idioma, si van al sitemap), sin
  `priority`: dos llamadas en total, en la caché de datos (300 s, etiquetas `cms:sitemap` y `seo`). Lo marcado con
  `sitemapInclude: false` o `noindex` (propio o de la plantilla) se quita, también del hreflang de su traducción. Si el índice no
  responde, las entidades salen del catálogo y se incluyen todas.
- **Caché del SEO de entidades**: `GET /seo/resolve` va a la caché de datos con `seo`, `seo:{tipo}` y `seo:{tipo}:{id}`; el id de
  aliados y zonas (que llegan por slug) sale de `GET /seo/index` (`entityIdFor`).
- **robots.txt / llms.txt**: rutas `src/app/robots.txt` y `src/app/llms.txt`. `robotsTxt` sin `User-agent` se suma a las reglas por
  defecto; con `User-agent` reemplaza el archivo. Siempre se agrega `Sitemap:`. `llms.txt` vacío se genera con páginas, zonas y ocasiones.
- **Etiquetas de caché** (§6): `seo`, `seo:settings`, `seo:{tipo}:{id}`, `cms:sitemap`. Las páginas son `force-dynamic` (se pintan
  por petición), pero los `fetch` con etiquetas sí van a la caché de datos (API-CMS §11) y la API las invalida al cambiar el SEO.
- **Títulos de los paneles**: cada pantalla de `/admin/**` y `/ally/(panel)/**` pone el suyo con `panelMetadata`
  (`src/web/panel/page-metadata.ts`, claves de `panel.nav`, `panel.crumbs`, `seo.nav`…) y la plantilla del diseño de cada área lo
  completa: «Reservas · Administración · ChefConnectMX», «Hoy · Panel del aliado · ChefConnectMX». Nunca se indexan.

## 4. Pendientes y salvedades

- El ancho en píxeles y los recortes de Google son aproximaciones (Arial; Google no publica su límite).
- «Título único» solo detecta repetidos ya guardados (la auditoría de la API compara lo publicado).
- La API no incrementa `hits` de redirecciones (el proxy no reporta visitas).
- Los ids del monitor de 404 son numéricos en la API (el contrato no fija el tipo); el adaptador los convierte a texto.
- **Título durante una navegación (metadatos en streaming de Next 16.5).** Para navegadores (no para los bots que solo leen HTML,
  que reciben los metadatos en el `<head>`), Next manda `generateMetadata` después del contenido. En una navegación del cliente
  —enlace o redirección de una Server Action— React quita el `<title>` anterior al pintar la página nueva y el nuevo llega cuando
  termina su `generateMetadata`: mientras, la pestaña queda sin título y sin `meta description`. Reproducción mínima (Chrome sin
  interfaz, local): desde `/es/allies`, clic en un perfil → `document.title === ''` y ningún `<title>` durante ~0,6 s, luego el del
  perfil; igual al iniciar sesión con `/es/login?next=%2Fchef%2Fmariana-ortega`. Hacia `/admin` o `/faq` el hueco no se nota
  (metadatos rápidos). El caso reportado (registrarse con `next` y quedarse sin título hasta la siguiente navegación) no se
  reprodujo con el inicio de sesión, que sigue el mismo camino. Es comportamiento de Next, no un error nuestro: el contenido del
  `<title>` llega completo en la respuesta RSC. Mitigación: `TitleFallback` (`src/components/seo/title-fallback.tsx`, en el diseño
  raíz) pone el título del sitio si el documento se queda sin `<title>` al navegar y lo quita cuando llega el de la página; además el
  SEO del perfil ya va en caché (índice + `resolve`), así que su `generateMetadata` tarda menos. No se desactivó el streaming
  (`htmlLimitedBots: /.*/`): retrasaría la respuesta de todas las páginas para todos los visitantes.
