# 02 · Referencias de diseño y lenguaje visual para el rediseño premium

Investigación para el rediseño de ChefConnectMX (marketplace de chefs, mixólogos y sommeliers privados en Bahía de Banderas y
Puerto Vallarta). Fecha del análisis: **7 de diciembre de 2026**. Complementa a
[`02b-content-inventory.md`](02b-content-inventory.md) (qué contenido hay y falta) y a [`../BRAND-AND-SEO.md`](../BRAND-AND-SEO.md)
(identidad ya aplicada: dorado `#B28D42`, carbón `#212529`, Montserrat).

> **Alcance.** Es una especificación de investigación, no código. No se modificó nada fuera de `docs/research/`. Se resumen y
> reinterpretan patrones; **no se copia texto, imagen ni código** de los sitios de referencia (las tipografías Moranga y Neue
> Haas de Marquet son de pago/propias y no se pueden usar).

## 0. Leyenda y método

| Marca   | Significado                                                                                                                                                                                                        |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **[M]** | **Medido**: leído del HTML, CSS o JS descargado, de los datos de interacción del propio sitio o de estilos computados en el navegador integrado (escritorio 1440×900; móvil 375×812 solo en Marquet) el 7-12-2026. |
| **[E]** | **Estimado / inferido**: deducido de nombres de clase, de capturas o de resúmenes de páginas; puede no ser exacto.                                                                                                 |
| **[P]** | **Propuesta** nuestra (no existe en las referencias).                                                                                                                                                              |
| **[D]** | Dato tomado de documentación pública de una librería (se cita la URL).                                                                                                                                             |

**Cómo se midió.** (1) HTML, CSS y JS de cada sitio descargados con `curl` y analizados (en el caso de Marquet se leyeron los
datos de interacciones de Webflow, 212 eventos y 63 listas de acciones, de forma estática, sin ejecutar código ajeno). (2) Estilos
computados y posiciones de sección con `javascript_tool` en el navegador integrado. (3) Capturas en escritorio y móvil.
(4) Las referencias ampliadas se leyeron con `WebFetch` (resumen de texto): ahí casi no hay datos de CSS, y se marca.

**Límites honestos.** El panel de capturas era pequeño (483×392 px), así que las decisiones de composición se apoyan en el DOM
y el CSS más que en la imagen. No pude abrir Godly ni Siteinspire; en Awwwards no logré confirmar premios concretos de sitios
gastronómicos (las fichas que revisé no mostraban distinción), por eso las referencias ampliadas se justifican por patrón, no por
premio. Rossini mostró un banner de cookies (Cookiebot): se rechazaron las no esenciales.

## 1. Hallazgos clave (lo que cambia nuestras decisiones)

1. **Los dos sitios usan mucho aire, pero lo llenan con tipografía gigante**, no con cajas. Marquet pone títulos de **138 px**
   (a 1440) en mayúsculas ligeras con interlineado **0.9**; Rossini, títulos de **142 px** en un serif Didone en minúsculas.
   Para el cliente ("nada de mucho espacio en blanco") la lección es: **el vacío se evita con escala tipográfica, imagen a sangre
   y estructura, no con relleno**.
2. **Solo Marquet evita de verdad el "bloque centrado"**: texto y títulos alineados a la izquierda sobre una rejilla de 12
   columnas con **94 vw** de ancho útil (márgenes de 3 vw) y una primera columna más ancha como "margen de índice". **Rossini sí
   centra** sus declaraciones (`col-start-2 col-span-10 text-center`) y tiene bloques de poco contenido: de Rossini se adopta la
   tipografía, la mecánica de revelado y las fichas técnicas, **no su composición centrada**.
3. **Rossini usa Montserrat** (300/400/600/700) como texto, igual que nuestra marca, y le añade **Bodoni Moda 28pt** para títulos
   [M]. Es la prueba más directa de que "Montserrat + un display de alto contraste" es una pareja viable para ChefConnectMX.
4. **Un solo vocabulario de easing sostiene la sensación premium.** Marquet usa casi todo con `outExpo`
   `cubic-bezier(0.19, 1, 0.22, 1)` y duraciones largas (1000–2000 ms, "frenado" al final); Rossini usa
   `cubic-bezier(0.21, 0.54, 0.3, 0.78)` a 1.1 s con cascada de 250 ms. Ambos solo animan `transform` y `opacity`.
5. **Ninguno respeta `prefers-reduced-motion`** en su CSS ni en su JS propio [M]; Marquet además fuerza **1 s de espera** antes
   de cada navegación y vuelca `console.log` en cada evento de scroll. Son anti-patrones que **no** copiaremos.
6. **El movimiento "caro" cuesta JS**: la home de Marquet envía ≈ **224 KB gzip** de JS (Webflow + jQuery + GSAP + ScrollTrigger +
   Lenis) y la de Rossini ≈ **237 KB gzip** (Nuxt/Vue + Swiper), más un video de 2.18 MB. Nuestro presupuesto propuesto para la capa
   de movimiento es **≤ 25 KB gzip** (sección 6.7).
7. **Contra-ejemplo útil: Take a Chef** (marketplace). Gana confianza con números, pasos, precios medios por persona y FAQ, pero su
   lenguaje visual es de plantilla. **Un marketplace premium necesita ambas cosas**: estética de hospitalidad de lujo y andamiaje de
   confianza visible.
8. **Hallazgo propio de contraste:** el dorado de marca `#B28D42` sobre crema `#F6F4EF` da **2.82:1** (falla incluso el mínimo de 3:1
   para elementos de interfaz). Sobre carbón da 4.98:1 y sobre negro 6.39:1. El texto dorado sobre fondo claro debe usar
   `brand-700` `#82652E` (4.96:1). Ver 6.4.

## 2. Marquet — <https://www.marquet.nyc/>

Catering boutique de Brooklyn y Nueva York. Es la referencia de **composición, tipografía y orquestación de scroll**.

### 2.1 Ficha técnica

| Dato                | Valor                                                                                                                                                                                                                                                  | Fuente |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| Plataforma          | Webflow (`data-wf-site`, `webflow.*.js`); publicada el 7-12-2026 (comentario en el HTML)                                                                                                                                                               | [M] S1 |
| Motor de movimiento | Interacciones de Webflow **IX2** (212 eventos, 63 listas de acciones) + **IX3** sobre **GSAP 3.15.0 + ScrollTrigger** (cargados desde el CDN de Webflow; las animaciones de la página no llaman a `gsap.*` directamente) + **Lenis 0.2.28** (jsDelivr) | [M] S1 |
| Fuentes             | **Moranga Light 300** (títulos, `.otf` subido al sitio), **Inter 300–700** (texto, Google), Neue Haas Grotesk 65 Md (`.otf` subido); además se carga un kit de Typekit; `font-display: swap`                                                           | [M] S1 |
| Altura de la home   | **26 213 px** a 1440×900 (≈ 29 pantallas); 21 202 px a 375×812                                                                                                                                                                                         | [M] S1 |
| Peso JS (gzip -9)   | Webflow `w3` 87 KB + `w2` 43 KB + `w1` 13 KB; jQuery 3.5.1 31 KB; GSAP 28 KB; ScrollTrigger 18 KB; Lenis 4 KB ⇒ **≈ 224 KB**. CSS: 22 KB gzip                                                                                                          | [M] S1 |
| Imágenes            | AVIF (muestras de 40–143 KB), `loading="lazy"` en 26 imágenes y `eager` en 10; `alt` vacío en casi todas                                                                                                                                               | [M] S1 |

### 2.2 Estructura de la home (alturas a 1440×900)

| #   | Sección (resumen propio)                                                                                                                             | Posición y alto [M]      | Cómo está construida                                                                                                                                                                                      |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | **Hero**: fondo oscuro con textura, una imagen vertical en forma de píldora con el logotipo partido en 8 letras encima y un texto circular debajo    | 0 – 2700 (300 vh)        | Capa `position: fixed` de 100 vh; el contenido posterior se desliza **por encima** de ella (efecto cortina). La píldora (27 em × 38 em, radio 14 em) crece hasta cubrir la pantalla al 65 % del recorrido |
| 2   | **Declaración** de marca en un párrafo enorme (Moranga 57 px, interlineado 1.4)                                                                      | 2844 – 3628 (784)        | En escritorio, 10 líneas con máscara que se retiran con el scroll; en móvil, un fundido simple                                                                                                            |
| 3   | **Servicios**: etiqueta + línea fina + título de 3 líneas apiladas + párrafo + 2 botones; dos imágenes (vertical 2:3 y horizontal 3:2) escalonadas   | ≈ 3630 – 4790            | Texto en columnas 1–5, imágenes en 1–4 y 1–10 de la rejilla [M]; `margin-top` distinto para escalonar                                                                                                     |
| 4   | **Carrusel horizontal de servicios**: 2 filas de 3 imágenes que se desplazan al hacer scroll y 3 títulos gigantes que se resaltan por turnos         | 4792 – 7492 (300 vh)     | Contenedor alto con contenido pegajoso; el scroll mueve las imágenes de 0 % a −51 % (con "smoothing" 90) y alterna opacidades 1 / 0.3 de los títulos                                                      |
| 5   | **Menú** en 5 bloques numerados (01.–05.): número en la columna 1, título de 2 líneas desde la columna 2, párrafo + botón, una imagen 2:3 por bloque | 7492 – 16 445 (≈ 8953)   | El bloque de texto es `position: sticky; top: 0; height: 100vh; mix-blend-mode: lighten`; la imagen sube desde `top: -20em` y **pasa por detrás** del texto fijo                                          |
| 6   | **La chef**: título "nombre + apellido" en 2 líneas, texto, 2 botones, tres imágenes con paralaje                                                    | 16 446 – 19 172 (2726)   | Misma plantilla de título + texto + imágenes que la sección 3                                                                                                                                             |
| 7   | **Bloque oscuro** (Instagram + testimonios): cambia el fondo de crema a casi negro por scroll                                                        | 19 171 – 24 502 (5331)   | Fondo y color del menú se interpolan entre `#f0ebe2` y `#1a1817` con el progreso del scroll (ver 2.9). El feed de Instagram es una tira horizontal con scroll "scrub" 0.8 (GSAP) de 0 % a −50 %           |
| 8   | **Testimonios** como lista con filas separadas por líneas finas                                                                                      | dentro de la sección 7   | Cada fila: nombre y ciudad en tipografía grande; al pasar el cursor aparece una píldora de color con la cita (solo escritorio y tableta)                                                                  |
| 9   | **Imagen a sangre** horizontal                                                                                                                       | 24 503 – 25 313 (55 vw)  | 100 vw de ancho, margen izquierdo −3 vw para salir del contenedor                                                                                                                                         |
| 10  | **Pie** de 100 vh: título gigante de invitación + botón, formulario de líneas subrayadas, datos de contacto, redes redondas                          | 25 313 – 26 213 (100 vh) | Título en `.h-large` (138 px) con máscara; botón "grande"                                                                                                                                                 |

### 2.3 Rejilla y proporciones [M]

- **Ancho útil `--full-width-site--desktop: 94vw`** (móvil 90 vw): márgenes de 3 vw por lado; no hay `max-width`. Los fondos y
  fotos "a sangre" usan `width: 100vw; margin-left: -3vw`.
- **Rejilla `_12-column`**: `grid-template-columns: minmax(auto,1fr) repeat(11, 1fr)` con hueco de **1.5 em (21.6 px a 1440)**.
  A 1440 la primera columna mide **113.75 px** y las demás **91.11 px**: la columna 1 es un **margen de índice** (aquí caen los
  números "01." y las etiquetas), el contenido arranca en la columna 2.
- **Colocaciones reales (`grid-area` del CSS):** texto de sección en columnas 1–5; párrafo de menú en 2–5 (2–6 en tableta, 2–9 en
  móvil grande); imágenes en 1–4 y 1–10; título de menú en 2–12; formulario del pie de 4 / 8 / 12 columnas según ancho; datos de
  contacto en 5–8 y redes en la columna 1. Todo asimétrico y alineado a la izquierda.
- **Proporciones de imagen:** verticales **2:3** (`aspect-ratio: 2/3`), horizontales **3:2**, banner a sangre **55 vw de alto**, hero
  en píldora **27 × 38 em (≈ 389 × 547 px)**. Esquinas de imagen **0.7 em (≈ 10 px)**; píldoras de **14 em**.
- **Altura de las tarjetas de imagen en escritorio:** 34 em (≈ 490 px).

### 2.4 Tipografía [M, a 1440 px; `body{font-size:1vw}` ⇒ 1 em = 14.4 px]

| Rol                           | Familia / peso                  | Tamaño (em → px a 1440)                            | Interlineado | Otros                                                                                 |
| ----------------------------- | ------------------------------- | -------------------------------------------------- | ------------ | ------------------------------------------------------------------------------------- |
| `.h-large` (títulos hero)     | Moranga **300**                 | 9.6 em → **138 px** (4.8 em móvil → 39.6 px a 375) | **0.9**      | MAYÚSCULAS, `-webkit-text-stroke .032em` del color de fondo, `mix-blend-mode: darken` |
| `.h-medium`                   | Moranga 300                     | 4.8 em → 69 px (≈ 34.7 px a 375)                   | 1.1          | minúsculas/normal; stroke `.015em`                                                    |
| `.ul-paragraph` (declaración) | Moranga 300                     | 3.97 em → 57 px                                    | 1.4          | stroke `.015em`                                                                       |
| `.h-small-extra`              | Moranga 300                     | 2 em → 29 px                                       | 1.0          | opciones de menú desplegable                                                          |
| `.large-paragraph`            | Inter **300**                   | 1.7 em → 24.5 px                                   | 1.4          | números "01." y títulos de cita                                                       |
| `.normal-pragraph`            | Inter **300**                   | 1.19 em → **17.1 px** (14 px a 375)                | 1.4 (24 px)  | texto corrido                                                                         |
| `.small-pragraph.bold-text`   | Inter **600** (300 sin negrita) | 0.93 em → 13.4 px                                  | 1.4          | etiquetas de sección ("Services", "Menu"…), sin mayúsculas ni tracking                |
| Botón `.main-button`          | Inter **400**                   | 1.19 em → 17.1 px                                  | —            | píldora: borde 1 px, `padding .7em 1.5em`, radio 2 em, fondo transparente             |

Notas: (1) El **trazo del color de fondo sobre las letras más `mix-blend-mode`** produce cortes visibles en los trazos finos al
superponer imágenes (se ve en mi captura de "Grazing Tables"); es un efecto frágil. (2) **Todo escala con el viewport (`vw`)**: a
375 px el texto base es de 8.25 px y los párrafos de 14 px; el sitio no respeta el tamaño de letra del usuario (WCAG 1.4.4).
(3) **Ni tracking ni versalitas en el texto**: la jerarquía viene del tamaño y del peso 300 vs 600.

### 2.5 Color [M]

| Token                        | Valor                                                 | Uso                                                                             |
| ---------------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------- |
| `--color--background-bright` | `#f0ebe2`                                             | fondo claro (hueso cálido); texto de secciones oscuras                          |
| `--color--background-dark`   | `#1a1817`                                             | fondo oscuro y texto principal (casi negro cálido)                              |
| Verde / azul / rosa claros   | `#b4ccba` · `#c2cdd8` · `#eeb4bb`                     | cortina de transición y menú (verde), píldoras de testimonio (rosa), pie (azul) |
| Acentos adicionales          | `#82addb`, `#f895a0`, `#82ca95`, `#f0c87b`, `#dbc1b4` | definidos en el tema; poco visibles en la home                                  |
| Línea fina                   | `#1a181766` (40 %) / blanco 30 %                      | separadores de 1 px y campos de formulario subrayados                           |

Contraste texto/fondo principal: `#1a1817` sobre `#f0ebe2` = **14.9:1**. Rasgo de diseño: **cada sección o servicio tiene un
color pastel propio** que solo aparece en transiciones y píldoras.

### 2.6 Imagen y video [M]

- **Sin video.** Fotografía de comida muy recortada (canapés sobre piedra oscura) con el sujeto ocupando casi todo el cuadro.
- **Hero**: píldora vertical sobre fondo de textura (opacidad 0.7 en CSS; la animación de entrada la lleva de 0 a 0.4). Al crecer
  cubre toda la pantalla con esquinas redondeadas visibles.
- **Paralaje de imágenes**: la foto (`.image-cover`) se desplaza de **−20 % a 0 %** dentro de su marco con `overflow: hidden`
  (29 imágenes comparten esta animación, "smoothing" 90) y, con GSAP ScrollTrigger, además `y: 0 → 5 em` con `scrub: 0.8`.
- **Hover de imagen**: zoom 1 → **1.1** en 1000 ms `outExpo`; salida 700 ms.
- Sin superposiciones oscuras de texto: el texto va sobre fondos lisos, nunca sobre la foto (salvo el logotipo del hero).

### 2.7 Espaciado, bordes y líneas [M, a 1440]

| Token                                   | Valor  | px a 1440 |
| --------------------------------------- | ------ | --------- |
| `--spacing--xxs`                        | 1.5 em | 21.6      |
| `--spacing--xs`                         | 2 em   | 28.8      |
| `--spacing--small`                      | 4 em   | 57.6      |
| `--spacing--medium`                     | 7 em   | 100.8     |
| `--spacing--large` (padding de sección) | 10 em  | **144**   |
| `--spacing--extra-large`                | 14 em  | **201.6** |

- Líneas de 1 px (`.thin-line`, `.line-menu`) bajo cada etiqueta de sección; **se "dibujan"** al entrar (ancho 0 → 100 %).
- Botones y campos: contorno de 1 px, sin relleno; campos de formulario con solo borde superior de 1 px a 40 %.
- Las secciones llevan **144 px arriba y abajo** y hasta 201 px: el aire existe, pero lo ocupan títulos de 138 px.

### 2.8 Navegación [M]

- **Barra fija** (`position: fixed`, `z-index: 101`, ancho 94 vw, `padding-top: 2 em`): logotipo SVG a la izquierda; a la derecha
  "Services +", "Menu", "About Us" (13 px, semibold, con subrayado de 1 px que se dibuja al pasar el cursor) y un botón píldora
  "Get In Touch". En móvil se oculta y aparece una hamburguesa de 2 líneas que se vuelve ✕.
- **El color de la barra se invierte según la sección que está debajo** (de `#f0ebe2` a `#1a1817`) mediante variables
  interpoladas por scroll.
- **Menú superpuesto** a pantalla completa (panel verde `#b4ccba`) con enlaces enormes de 2 líneas; **sin cursor personalizado**
  (solo `cursor: pointer`).
- Submenú "Services" desplegable de 3 elementos con puntos que aparecen.
- **Transiciones de página**: cortina verde de 100 vh que cubre la pantalla antes de navegar.

### 2.9 Movimiento (datos reales de Webflow IX2/IX3 y de `<script>` de la página)

Webflow `outExpo` = `cubic-bezier(0.190, 1, 0.220, 1)` (cadena `ease-out-expo` del runtime, S1).

| Efecto                                    | Disparador                      | Propiedades                                                                                                                                                                       | Duración                                                                                     | Easing                         | Retardo / cascada                                                                    |
| ----------------------------------------- | ------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | ------------------------------ | ------------------------------------------------------------------------------------ |
| **Cortina al cargar**                     | fin de carga                    | `.transition-layout` (fijo, `#b4ccba`) ancho 100 % → 0                                                                                                                            | 1000 ms (tras 500 ms de estado inicial)                                                      | outExpo                        | —                                                                                    |
| **Cortina al salir**                      | clic en enlaces (8 clases)      | ancho 0 → 100 %; **`setTimeout(…, 1000)` antes de `location = href`**                                                                                                             | 1000 ms                                                                                      | outExpo                        | **retraso artificial de 1 s en cada navegación**                                     |
| **Intro del hero**                        | fin de carga                    | letras del logotipo `y: 12 em → 0`; capas de fondo `scale 2 → 1` y `0.2 → 1`; imagen `1.05 → 1`; textura `opacity 0 → 0.4`; texto circular `opacity 0 → 1`; barra `y: −100 % → 0` | letras 1200 ms (1500 la última); escalas 3000–4000 ms; texto circular 2000 ms; barra 2000 ms | outExpo                        | letras desde 800 ms, **+100 ms entre piezas**; texto circular 2200 ms; barra 2400 ms |
| **Hero que se expande (scrub)**           | scroll, 300 vh                  | píldora `27×38 em → 100×100 em` hasta el 65 % del recorrido y luego `y: 0 → −20 em`; letras bajan `0 → 12 em` entre 8 % y 26 % y se desvanecen; texto circular se apaga al 12 %   | ligado al scroll ("smoothing" 90)                                                            | lineal                         | escalonado por keyframes (8, 11, 14, 17, 20, 23, 26 %)                               |
| **Revelado de encabezado de sección**     | entra en vista (offset 30 %)    | bloque `y: 2 em → 0`; etiqueta `opacity 0 → 1`; línea `width 0 → 100 %`                                                                                                           | **2000 ms** (estado inicial en 500 ms)                                                       | outExpo                        | —                                                                                    |
| **Revelado de título grande**             | offset 20 %                     | `.h-large` `y: 1 em → 0` dentro de contenedor con `overflow: clip` (efecto máscara)                                                                                               | 2000 ms                                                                                      | outExpo                        | cada línea es un contenedor aparte                                                   |
| **Revelado de bloque (subir y aparecer)** | offset 10–20 %                  | `y: 4 em → 0` y `opacity 0 → 1`                                                                                                                                                   | movimiento 1500 ms · opacidad 2000 ms                                                        | outExpo                        | —                                                                                    |
| **Paralaje de imágenes**                  | scroll (entrar a salir)         | `.image-cover` `y: −20 % → 0` (IX2) y `y: 0 → 5 em` (GSAP, `scrub: 0.8`)                                                                                                          | ligado al scroll ("smoothing" 90)                                                            | lineal                         | —                                                                                    |
| **Carrusel horizontal de servicios**      | scroll, 300 vh                  | contenedor de imágenes `x: 0 → −51 %`; imágenes escaladas `x: −3.5 em → 0 → −7 em`; títulos 1 ↔ 0.3 de opacidad                                                                   | ligado al scroll ("smoothing" 90)                                                            | lineal                         | keyframes en 0 / 20 / 50 / 55 / 60 %                                                 |
| **Texto fijo con imágenes que pasan**     | scroll, bloque de menú          | texto `position: sticky`; líneas del título suben `100 % → 0` entre 15–25 % y salen a 38 %; segunda línea 40–63 %; tercera 65–90 %                                                | ligado al scroll ("smoothing" 95)                                                            | lineal                         | keyframes                                                                            |
| **Cambio claro ↔ oscuro**                 | scroll                          | `background-color` y variable de color del menú entre `#f0ebe2` y `#1a1817`                                                                                                       | cruce en ≈ 8 % del recorrido ("smoothing" 80–90)                                             | lineal                         | —                                                                                    |
| **Subrayado de enlace**                   | hover                           | `.line-menu` `width 0 → 100 %` (precedido de un reinicio a 0 de 500 ms)                                                                                                           | 800 ms                                                                                       | outExpo                        | —                                                                                    |
| **Zoom de imagen**                        | hover                           | `.image-cover` `scale 1 → 1.1`; salida a 1                                                                                                                                        | 1000 ms · salida 700 ms                                                                      | outExpo                        | —                                                                                    |
| **Fila de testimonio**                    | hover (solo escritorio/tableta) | texto superior sube `−100 %` mientras entra una copia inferior; punto `scale 1 → 2`; píldora rosa `scale 0 → 1` con la cita                                                       | 700–800 ms (la cita aparece a 800 ms con retardo 200 ms)                                     | outExpo                        | —                                                                                    |
| **Botón**                                 | hover                           | `transition: background-color .3s, color .3s cubic-bezier(.165,.84,.44,1)`; otras `all .2 s` / `.3 s`                                                                             | 300 ms                                                                                       | `cubic-bezier(.165,.84,.44,1)` | —                                                                                    |
| **Menú superpuesto: abrir**               | clic en hamburguesa             | panel `ancho 0 → 100 %`; líneas de enlaces `y: 100 % → 0`; hamburguesa → ✕ (`rotate ±45°`); pie `opacity 0 → 1`                                                                   | panel 1000 ms · enlaces 1000 ms · ✕ 600 ms · pie 800 ms                                      | outExpo                        | enlaces desde 400 ms, **+100 ms por enlace**; pie a 1100 ms                          |
| **Desplazamiento suave**                  | rueda del ratón                 | Lenis 0.2.28: `duration: 1.2`, `easing: min(1, 1.001 − 2^(−10 t))`, `mouseMultiplier: 1`, `smoothTouch: false`, `touchMultiplier: 2`                                              | 1.2 s                                                                                        | expo-out                       | —                                                                                    |

Varios efectos de hover (testimonios, menú) están restringidos a los breakpoints `main` y `medium` de Webflow: **no existen en
móvil** [M].

### 2.10 Responsive [M]

Puntos de corte del CSS: `991`, `767`, `479` (máximos) y `1280`, `1440` (mínimos). El tamaño base del `body` cambia a **1.3 vw
(≤ 991)**, **1.7 vw (≤ 767)** y **2.2 vw (≤ 479)**.

| Ancho medido | Tamaño base (`body`) | Contenedor           | Título `.h-large`               | Cambios                                                                                                                                                                   |
| ------------ | -------------------- | -------------------- | ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1440         | 1 vw = 14.4 px       | 94 vw = 1353.6 px    | **138.2 px** (interlineado 124) | Rejilla de 12 columnas completa, secciones pegajosas, carrusel horizontal, menú de texto visible                                                                          |
| 375 (≤ 479)  | 2.2 vw = 8.25 px     | **90 vw = 337.5 px** | **39.6 px** (interlineado 35.6) | Menú de texto oculto y hamburguesa visible; texto pegajoso del menú pasa a `static`; imágenes 2:3 de ≈ 528 px de alto; píldora del hero de 223 × 313 px; párrafo de 14 px |

Los pasos intermedios (991 y 767) no se midieron en el navegador; en el CSS el título pasa por 8.5 em en uno de ellos [E: orden
de las reglas].

### 2.11 Rendimiento y accesibilidad

- **Bien:** AVIF, `lazy`, fuentes con `swap`, transformaciones solo con `transform`/`opacity` (y `width` en cortinas).
- **Mal [M]:** sin `prefers-reduced-motion` en CSS ni JS propio; `console.log` en cada scroll (script de Lenis);
  **navegación retrasada 1 s**; los enlaces dependen de JS para navegar (se cancelan con `preventDefault`); recarga forzada
  en `pageshow` persistido (anula la caché de ida y vuelta); tamaños `vw` sin respetar la preferencia del usuario; `alt` vacío en
  casi todas las fotos; lista de 26 000 px de scroll.

### 2.12 Qué adaptar y qué no

**Adaptar (inspiración, no copia):**

1. **Hero con imagen en forma de píldora/arco que se expande a pantalla completa con el scroll.** Para nosotros el arco se
   vuelve la **campana (cloche)** del pin de la marca (ver 6.1).
2. **Títulos gigantes de peso ligero en 2–3 líneas con máscara de revelado** (cada línea en un contenedor `overflow: clip`).
3. **Columna de índice** (números "01.", etiquetas) + contenido desde la columna 2; **texto pegajoso con imágenes que pasan por
   detrás**, para "Cómo funciona" y para la ficha de aliado.
4. **Cambio claro ↔ oscuro de secciones y de la barra** por scroll, con el menú que se invierte.
5. **Líneas finas que se dibujan** bajo etiquetas de sección y filas de lista.
6. **Imágenes dentro de marcos con paralaje** y alternancia de proporciones 2:3 / 3:2.
7. **Menú superpuesto** con enlaces grandes que suben desde máscaras, en cascada de 100 ms.
8. **Testimonios como lista con línea fina y revelado al pasar el cursor** (solo cuando existan reseñas reales).
9. **Pie gigante de invitación** (título + botón).
10. **Transición de página con cortina**, pero **corta** y solo en navegaciones principales (ver 6.7).

**No encaja con ChefConnectMX:**

- Tamaños `vw` sin tope ni `rem` (accesibilidad), hero de 300 vh y página de 26 000 px (un marketplace necesita llegar rápido
  al catálogo).
- Retraso artificial de 1 s en la navegación, `console.log` en scroll, recarga en `pageshow`.
- Trazo de color de fondo + `mix-blend-mode` en el texto (artefactos).
- Paleta pastel (verde, rosa, azul) frente a dorado/negro; tipografías de pago (Moranga, Neue Haas).
- Márgenes de sección de 144–201 px (el cliente no quiere mucho blanco).
- Narrativa de una sola chef: nuestro caso es un catálogo de muchos aliados, con filtros y reservas.

## 3. Rossini Caviar — <https://rossinicaviar.com/>

Productor de caviar y proveedor de restaurantes con estrella Michelin. Es la referencia de **tipografía serif + sans, mecánica de
revelado con CSS, fichas técnicas finas y carruseles que sangran fuera de la pantalla**.

### 3.1 Ficha técnica

| Dato              | Valor                                                                                                                                                                                                                                                                                                        | Fuente |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| Plataforma        | **Nuxt (Vue; estructura `_nuxt/entry.*.js` de Nuxt 3) + Tailwind**, contenido de WordPress (campos ACF: bloques `block_hero`, `block_title`, `block_product_slider`…)                                                                                                                                        | [M] S2 |
| Movimiento        | **CSS puro** (transiciones + clases `preReveal` → `reveal`) activado por `IntersectionObserver`; **Swiper** (carrusel); escuchas de `scroll` propias para paralaje. **No encontré GSAP, Lenis ni otra librería de movimiento en los chunks de la home** (puede haber módulos de carga diferida no revisados) | [M] S2 |
| Fuentes           | **Montserrat** 300/400/600/700 (texto, Google); **Bodoni Moda 28pt** 500/600/700 + cursiva (títulos, `woff2`, `font-display: swap`)                                                                                                                                                                          | [M] S2 |
| Altura home       | **9785 px** a 1440×900 (≈ 11 pantallas)                                                                                                                                                                                                                                                                      | [M] S2 |
| Peso JS (gzip -9) | `entry` 132 KB + `swiper-vue` 51 KB + `checkmateSingle` 36 KB + `SiteFooter` 18 KB + otros ⇒ **≥ 237 KB**; CSS 38.6 KB + 4.7 KB. Video del hero: **2.18 MB** (`mp4`, `autoplay muted loop playsinline`)                                                                                                      | [M] S2 |
| Imágenes          | `<picture>` con 4–6 recortes por breakpoint (p. ej. 720 y 1080 px), `loading="lazy"` en 34; JPG/PNG (sin AVIF/WebP)                                                                                                                                                                                          | [M] S2 |
| Consentimiento    | Cookiebot: banner modal que **cubre el hero** en la primera visita                                                                                                                                                                                                                                           | [M] S2 |

### 3.2 Estructura de la home (posición y alto a 1440×900) [M]

| #   | Bloque (`block_*`)          | Posición / alto         | Qué hay (resumen propio)                                                                                                                                                                                |
| --- | --------------------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0   | Encabezado fijo             | 128 → 80 px             | 3 columnas `2fr 1fr 2fr`: enlaces en mayúsculas a la izquierda, logotipo al centro, tienda/carrito/hamburguesa a la derecha. Fondo `#fdfaf3`                                                            |
| 1   | `block_hero`                | 128 / 764 px            | **Video a ancho completo** con 8 px de margen lateral (`px-2`), capa `hero-overlay`, logotipo blanco anclado abajo-centro (80 px móvil → **180 px** escritorio). Escala 0.95 → 1 al hacer scroll        |
| 2   | `block_title` (declaración) | 988 / 88                | Texto corto en mayúsculas pequeñas, **centrado** en columnas 2–11 (3 frases)                                                                                                                            |
| 3   | `block_title` (título)      | 1172 / 316              | "our **caviar**" a 142 px, la segunda palabra en cursiva                                                                                                                                                |
| 4   | `block_product_slider`      | 1584 / 611              | Cabecera **vertical girada** a la izquierda ("explore our rossini caviar"); **Swiper** de 7 tarjetas con dos imágenes por producto, centrado y con `overflow: visible`                                  |
| 5   | `block_title` ×2            | 2291 / 380 y 2768 / 174 | "conscious luxury" + línea corta; "specifications and sensory guide" (mezcla de cursiva y redonda)                                                                                                      |
| 6   | `block_products_grid`       | 3038 / 2109             | 8 **fichas técnicas** de 320 px (`w-80`), con hueco horizontal de 128 px y centradas: imagen de grano, nombre en cursiva, lista `dl` en mayúsculas con 5 parámetros (color, sal, grano, textura, sabor) |
| 7   | `block_product_specs`       | 5243 / 915              | Panel sobre `#e9e5db` con **corchetes y puntos dorados que se dibujan**, etiqueta vertical "specifications", selector de miniaturas con `snap-x`                                                        |
| 8   | `block_text`                | 6254 / 613              | 3 columnas de texto (`max-w-xs` = 320 px) con un título "michelin partner" y botón                                                                                                                      |
| 9   | `block_statement_slider`    | 6963 / 492              | **Palabra gigante en contorno** (SVG de 200 % del ancho, color `#dbe0df`) que se desplaza horizontalmente con el scroll; copia al 50 % en sentido contrario                                             |
| 10  | `block_text_image`          | 7550 / 787              | Texto y foto en 6 + 6 columnas (foto con paralaje); texto en `max-w-sm` (384 px) de contacto                                                                                                            |
| 11  | `block_newsletter`          | 8433 / 608              | Imagen + formulario de boletín, con `translate-y-36` para romper la alineación                                                                                                                          |
| 12  | Pie                         | —                       | Enlaces y datos legales                                                                                                                                                                                 |

### 3.3 Rejilla y proporciones [M]

- Mismo patrón en casi todos los bloques: `article` con `px-8 sm:px-10` y `2xl:container mx-auto`; **rejilla `md:grid grid-cols-12
md:gap-x-2` (8 px)**; contenido en `col-start-2 col-span-10` (**centrado** en titulares y declaraciones).
- Excepciones asimétricas: texto + imagen en **6 + 6** con el texto en `max-w-sm`; tres columnas de `max-w-xs`; detalle técnico con
  `lg:col-span-8` + `lg:col-span-3`; etiquetas **verticales** (`writing-mode: vertical-rl; transform: rotate(180deg)`) que ocupan el
  margen izquierdo.
- **Ritmo vertical:** `mb-10 md:mb-24` entre bloques (**40 px móvil, 96 px escritorio**), mucho menos que Marquet (144 px).
- Hero: **764 px de alto** (100 vh menos el encabezado), 8 px de margen lateral.
- Tarjetas de producto: alto `80vh` (mín 450, máx 550 px), `padding: 4 rem`. Es la fuente de gran parte del aire.

### 3.4 Tipografía [M, a 1440 px; `rem = 16 px`]

| Rol                      | Familia                  | Tamaño (móvil → 768 → 1280+)                                                                          | Interlineado          | Otros                                                   |
| ------------------------ | ------------------------ | ----------------------------------------------------------------------------------------------------- | --------------------- | ------------------------------------------------------- |
| `h1` (títulos de bloque) | **Bodoni Moda 28pt** 400 | 3.333 rem (53 px) → 5.556 rem (89 px) → **8.889 rem (142 px)**                                        | 1 (en móvil = tamaño) | `text-transform: lowercase`; `em` en cursiva a peso 400 |
| `h2`                     | Bodoni Moda              | 2.222 → 3.333 → 5.556 rem (89 px)                                                                     | 1                     | minúsculas                                              |
| `h3`                     | Bodoni Moda              | 1.778 → 2.222 → 3.333 rem (**53 px**)                                                                 | 1                     | minúsculas                                              |
| `h4`                     | Bodoni Moda              | 2.222 rem                                                                                             | —                     | minúsculas; nombres de ficha en cursiva                 |
| `h5`                     | Montserrat **600**       | 1.333 rem (21 px) en la regla base; el `h5` medido en la home medía 12.4 px por una clase de utilidad | —                     | tracking **0.1 em**                                     |
| `h6` (etiquetas)         | Montserrat 400           | 0.778 rem → **12.4 px**                                                                               | 1.5 (18.7 px)         | **MAYÚSCULAS**                                          |
| Navegación               | Montserrat 400           | 12.4 px                                                                                               | —                     | MAYÚSCULAS, `letter-spacing: 1px`                       |
| Texto `p`                | Montserrat 400           | 0.778 rem → **12.4 px** (0.667 rem = 10.7 px en fichas)                                               | **24 px**             | **cuerpo diminuto**                                     |
| Fichas `dl`              | Montserrat (`dt` 600)    | 0.667 rem = 10.7 px                                                                                   | —                     | MAYÚSCULAS, `tracking-widest` (0.1 em)                  |

Rasgo de diseño: **minúsculas Didone gigantes + cursiva para una palabra clave + etiquetas en MAYÚSCULAS diminutas** crean
contraste de escala y de tono sin color. El peso del texto de cuerpo es pequeño (12.4 px) y **no se debe copiar**.

### 3.5 Color [M]

| Token / uso                                         | Valor                                                                         | Contraste                                                 |
| --------------------------------------------------- | ----------------------------------------------------------------------------- | --------------------------------------------------------- |
| Fondo de página y encabezado                        | `#fdfaf3`                                                                     | texto `#000` sobre él = **20.1:1**                        |
| Panel "arena" (`bg-sand`)                           | `#e9e5db`                                                                     | —                                                         |
| Detalle dorado (corchetes, puntos, líneas de ficha) | `#dac284`                                                                     | sobre `#fdfaf3` = 1.67:1 (decorativo; no usar para texto) |
| Palabra gigante en contorno                         | `#dbe0df`                                                                     | 1.28:1 (decorativo)                                       |
| Botón primario                                      | relleno `#000`, glifo `#e9e5db`; en hover pasa a transparente con borde negro | —                                                         |
| Selector de miniatura (hover/activo)                | `#fffef9` al 50 %                                                             | —                                                         |

Paleta de **tres neutros cálidos + un dorado pálido solo como filete**. No hay color de acento en botones.

### 3.6 Imagen y video

- **Video de hero** `Jacob-very-short-v3-compressed.mp4` de **2.18 MB**, a pantalla casi completa, con capa `hero-overlay`.
  No hay fotografía a sangre en el resto de la página: el resto son **recortes de producto** (PNG sobre fondo neutro), un par
  de fotos con paralaje y una foto de contacto.
- **Paralaje de imagen (`ParallaxImage`)**: la foto es 150 px más alta que su marco y su `margin-top` aumenta `offset/100 ×
progreso` px con el scroll (progreso 0–100 de la sección), con `transition: 200 ms ease-out` como suavizado.
- **Tarjeta de producto**: dos imágenes por tarjeta; la primera parte desplazada `+20 %` en X y la segunda `−20 %`, y vuelven a 0
  con `transition: transform 1 s ease-in-out .25 s` (revela "envase + huevas").

### 3.7 Navegación [M]

- **Encabezado** de 3 columnas (`2fr 1fr 2fr`), `position: fixed`, fondo `#fdfaf3`, **se contrae al hacer scroll**: de 128 px a
  **80 px** (se quita `sm:my-6`) y el logotipo pasa de 288 px a 208 px, con `duration-300` (0.3 s, `cubic-bezier(.4,0,.2,1)`).
- Menú móvil/hamburguesa con enlaces en la misma fuente de títulos (clase `burger-menu-item`: Bodoni, minúsculas); no inspeccioné
  el panel abierto.
- **Sin cursor personalizado.** El carrito (`cart-popup`) es un panel; hay una pestaña lateral fija de Cookiebot.

### 3.8 Movimiento (CSS y JS leídos)

| Efecto                                    | Disparador                                                                                                       | Propiedades                                                                                                                                              | Duración                                                                     | Easing                                | Retardo / cascada                                                                   |
| ----------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- | ------------------------------------- | ----------------------------------------------------------------------------------- |
| **Revelado genérico**                     | `IntersectionObserver`, `rootMargin: -20% 0px`, `threshold: 0`, **una sola vez** (cambia `preReveal` → `reveal`) | clases de abajo                                                                                                                                          | —                                                                            | —                                     | —                                                                                   |
| **Título por líneas** (`.title-slide-in`) | idem                                                                                                             | `translateY(2 rem) → 0`, `opacity 0 → 1`, por hijo `h*:nth-child(n)`                                                                                     | línea 1: **1.1 s** · 2: **0.95 s** · 3: **0.8 s** · 4: **0.65 s**            | `cubic-bezier(0.21, 0.54, 0.3, 0.78)` | retardos **0 / 0.25 / 0.5 / 0.75 s** (las cuatro líneas terminan entre 1.1 y 1.4 s) |
| **Subir y aparecer**                      | idem                                                                                                             | `translateY(20 px) → 0`, `opacity` (`.slide-in-up-fade`)                                                                                                 | 0.5 s                                                                        | `ease-out`                            | `--delay` por elemento                                                              |
| **Entrar desde la izquierda**             | idem                                                                                                             | `translateX(20 px) → 0` (botones)                                                                                                                        | 0.5 s                                                                        | `ease-out`                            | `--delay`                                                                           |
| **Fundido de diapositivas**               | idem (`rootMargin: -40% 0px`)                                                                                    | `opacity 0 → 1` (`.fade-in`)                                                                                                                             | 0.5 s                                                                        | `ease-out`                            | **`--delay: 200 ms × índice`**                                                      |
| **Escala del hero**                       | scroll (listener propio)                                                                                         | `transform: perspective(800px) scale(s)` con `s = min(1, 0.95 + 0.0005 × progreso × 3.5)`                                                                | transición 300 ms                                                            | `ease-out`                            | —                                                                                   |
| **Paralaje de imagen**                    | scroll                                                                                                           | `margin-top` de la imagen = `offset/100 × progreso` px (offset 150)                                                                                      | transición 200 ms                                                            | `ease-out`                            | —                                                                                   |
| **Palabra gigante a la deriva**           | scroll                                                                                                           | `translate(−ancho × progreso/100 px, 4 vw)`; copia al 50 % con `translateX(+…)`; factor de amortiguación 0.5                                             | transición 200 ms                                                            | `ease-out`                            | —                                                                                   |
| **Carrusel**                              | clic en flechas / arrastre (Swiper)                                                                              | `slideNext(1000)`; `centeredSlides`, `spaceBetween: 15`; `slidesPerView`: 1 → **1.5 (≥425)** → 2 (640) → 2.75 (768) → 3.5 (1024) → 4 (1280) → 4.5 (1536) | 1000 ms                                                                      | Swiper por defecto                    | tarjetas escalonadas 200 ms                                                         |
| **Tarjeta de producto**                   | hover / activa                                                                                                   | las dos imágenes pasan de `±20 %` en X a 0                                                                                                               | **1 s** (+0.25 s de retardo)                                                 | `ease-in-out`                         | —                                                                                   |
| **Corchetes de ficha**                    | revelado de la ficha                                                                                             | borde que se dibuja: ancho → `--bracket-width`, luego alto; puntos dorados `opacity`; línea de cada parámetro `width 0 → …`                              | ancho **0.5 s** `ease-out`, alto **0.25 s** con retardo 0.5 s; puntos 0.25 s | `ease-out`                            | —                                                                                   |
| **Selector de miniaturas**                | hover                                                                                                            | fondo `#fffef9`/50 %                                                                                                                                     | 0.5 s                                                                        | `cubic-bezier(0,0,.2,1)`              | —                                                                                   |
| **Botón de enlace**                       | hover                                                                                                            | `opacity`; el icono (`rect`) pasa de relleno a vacío con borde                                                                                           | 0.25 s (icono 0.2 / 0.5 s)                                                   | `ease-in-out`                         | —                                                                                   |
| **Encabezado**                            | scroll                                                                                                           | alto 128 → 80 px; logotipo 288 → 208 px                                                                                                                  | 0.3 s                                                                        | `cubic-bezier(.4,0,.2,1)`             | —                                                                                   |

### 3.9 Responsive [M]

- Tailwind: `sm 640 · md 768 · lg 1024 · xl 1280 · 2xl 1536`. `h1` pasa de **53 px (móvil)** a 89 px (≥ 768) a **142 px (≥ 1280)**
  con interlineado `1`.
- Menú de texto del encabezado visible solo desde `xl` (1280); antes, hamburguesa. Carrito y "Shop" desde `md`.
- La etiqueta vertical del carrusel deja de ser absoluta en móvil (`vertical-header` pasa a `relative`).
- Fichas en `flex-wrap` con `gap-x-32` (se apilan en móvil); selector de miniaturas con `snap-x` y scroll horizontal.

### 3.10 Rendimiento y accesibilidad

- **Bien:** reveals por CSS (sin JS por frame), `lazy` en 34 imágenes, `<picture>` con recortes por breakpoint, fuentes con `swap`.
- **Mal [M]:** **sin `prefers-reduced-motion`** (ni CSS ni JS; el video se reproduce siempre); **texto de cuerpo de 12.4 px**;
  banner de cookies sobre el hero; ≥ 237 KB gzip de JS y 2.2 MB de video; titulares todos en minúsculas; escuchas de `scroll` sin
  `requestAnimationFrame` ni opción `passive` (se ve en el código de `CmScrollObserver`).

### 3.11 Qué adaptar y qué no

**Adaptar:**

1. **Pareja Montserrat + display Didone con una palabra en cursiva** (opcional, ver 6.3).
2. **Revelado por `IntersectionObserver` con CSS** (cero JS por frame), con el sistema de líneas escalonadas y la curva
   `cubic-bezier(0.21, 0.54, 0.3, 0.78)`.
3. **Cabecera de 3 columnas** que se contrae al hacer scroll (128 → 80 px).
4. **Carrusel centrado con `overflow: visible`** que sangra fuera de la pantalla, para aliados y galerías.
5. **Etiquetas verticales giradas** en el margen: un recurso para llenar márgenes en lugar de dejarlos vacíos.
6. **Fichas técnicas con `dl` en mayúsculas diminutas y filetes dorados que se dibujan**, para la "ficha del aliado" (tipo, zona,
   precio por persona, capacidad, idiomas, dieta).
7. **Palabra gigante en contorno que deriva con el scroll** como textura decorativa de pie o de transición ("CHEF · MIXÓLOGO ·
   SOMMELIER").
8. **Texto + imagen 6/6 asimétrico** con paralaje de 150 px.
9. **Hero en video corto o foto a ancho completo** con logotipo anclado abajo.

**No encaja:**

- **Composición centrada y bloques casi vacíos** (titulares sueltos de 88–316 px de alto): contradice el brief. Solo se usan
  variantes alineadas a la izquierda.
- **Texto de cuerpo y navegación de 12.4 px**: no aceptable para accesibilidad.
- **Todo en minúsculas** (incluye nombres propios y topónimos): en español perjudica la lectura de nombres de aliados y zonas;
  se reserva a titulares cortos.
- **Tarjetas con `padding: 4 rem` y altura mínima de 450 px**: producen aire sin información.
- **Patrón de tienda/carrito**: nuestro flujo es solicitud → aceptación → pago.
- **Recortes de producto sobre fondo neutro**: nuestro tema son personas, platos y escenas.
- **Cookiebot modal sobre el hero y ≥ 237 KB de JS**.

## 4. Referencias ampliadas (hospitalidad de lujo y marketplaces)

Resúmenes obtenidos con `WebFetch` (texto) y HTML; lo que no pudo medirse se marca **[E]**.

| Sitio                                                                  | Tipo                            | Qué se observó                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | Patrón útil para nosotros                                                                                                                            | Evitar                                                                                                    | Fuente  |
| ---------------------------------------------------------------------- | ------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- | ------- |
| **Eleven Madison Park** (restaurante Michelin, Nueva York)             | Hospitalidad de lujo            | Squarespace. Tipografías **EB Garamond** + **Inter Tight** [M, HTML]. Home reducida a: encabezado con _Reservations / About / Shop_, **pase de 19 fotografías** (chefs, platos, coctelería, vino, sala, granja), **un único botón de reserva** (externo) y un pie denso (contacto, boletín, enlaces, sello Relais & Châteaux)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | **Una acción dominante repetida**; fotos que mezclan **personas + producto + lugar** (cuenta la historia en imágenes); restricción y serif clásico   | Home casi solo con pase de fotos (sin contenido que ayude a decidir); error visible en el boletín del pie | S3      |
| **Aman** (hoteles y resortes de lujo)                                  | Hospitalidad editorial          | Barra superior escasa con una sola acción de reserva; menú de **exploración jerárquica** región → país → propiedad; **etiquetas pequeñas en mayúsculas sobre títulos mayores**; tres proporciones de imagen (casi cuadrada, vertical, banner ancho) [E por falta de CSS]; pie muy denso                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            | **Tres proporciones de imagen para dar ritmo**; jerarquía etiqueta-título-frase corta; barra superior sobria con una acción                          | Menú de tres niveles (nuestro catálogo tiene 3 tipos y zonas: se aplana)                                  | S4      |
| **Noma** (restaurante, Copenhague)                                     | Hospitalidad editorial          | WordPress. Fotografía editorial grande, **una idea por bloque**, módulos de historia (tienda, cartas, proyectos, residencias); reservas por plataforma externa, el mismo botón en héroe y pie; solo la regla de `prefers-reduced-motion` de WordPress core [M]                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | **Módulos editoriales** que cuentan marca (historia del aliado, "cartas del equipo")                                                                 | Dispersar la conversión en enlaces a sitios externos                                                      | S5      |
| **Take a Chef** (marketplace de chefs a domicilio)                     | Contraste de marketplace        | Fuentes **Alata + Nunito Sans**, carrusel Swiper [M]. Orden de la home: héroe + tagline, galería, **cómo funciona en 3 pasos** con video de 1 min, CTA repetido ("Empezar mi solicitud" con tranquilizador "sin compromiso"), **cuadrícula de chefs uniforme** (retrato, nombre, ciudad en cursiva, valoración y número de reseñas, "Nuevo" si no tiene), **valoración global 4.72 sobre ≈ 276 000 reseñas** con notas por categoría (chef, calidad de la comida, presentación, limpieza), menús de ejemplo, estadísticas y logos, directorio de ciudades. En su página de lujo: **flujo de 5 pasos**, menús de ejemplo de 4 tiempos, **precio medio por persona decreciente con el tamaño del grupo (≈ USD 136 para parejas, ≈ 109 para 13 o más)**, FAQ (¿viajan los chefs?, permiso del anfitrión, cocina necesaria, varios días, bebidas) y políticas (menú ajustable tras reservar, el chef deja la cocina limpia, sin cobro si no hay chef en el destino); cifras: más de 2 900 clientes, 4.8/5 [cifras vistas el 7-12-2026] | **Andamiaje de confianza**: cifras, notas por categoría, precio medio transparente, políticas visibles, FAQ específico, "sin compromiso" bajo el CTA | **Tarjetas de chef uniformes tipo plantilla**; lenguaje visual genérico                                   | S6, S7  |
| **Mr & Mrs Smith** (marketplace curado de hoteles boutique)            | Marketplace premium             | Cabecera utilitaria con línea telefónica de especialistas; **buscador de 3 campos** (destino, fechas, huéspedes); héroe + garantías (mejor precio, extras gratis); lista de propuesta de valor (hoteles **visitados personalmente**, regalo de llegada, recompensas); **mosaicos de colecciones por tema** (spa, esquí, mascotas, luna de miel) repetidos [E: bloques duplicados]                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | **Curaduría por tema = nuestras "Ocasiones"**; declaración de "verificado personalmente"; línea de concierge (WhatsApp)                              | Filas de mosaicos repetidas; menú no visible en el texto extraído                                         | S8      |
| **Restaurant SIN** (Gante) y **Ronin** (Dubái)                         | Restaurantes de diseño premiado | SIN: Webflow Interactions + **GSAP + Lenis** (ficha de Webflow, S9). Ronin: movimiento "con GSAP" y desplazamiento Lenis (resumen de búsqueda, S10; no verifiqué el sitio) [E]                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | Evidencia de que **GSAP + Lenis** es la pila habitual en restaurantes premium                                                                        | —                                                                                                         | S9, S10 |
| **Cookly** (clases de cocina)                                          | Contraste                       | Fuentes **Lora + Raleway + Caveat** (cursiva manuscrita) [M, CSS en línea]; color verde `#2d4632`; resto [E]                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | —                                                                                                                                                    | **Tipografía manuscrita y fotos de estilo de vida genéricas**                                             | S11     |
| **Plantillas "SERVED" y "Maison Noir"** (Framer, chef privado de lujo) | Plantillas                      | Ficha de la plantilla: diseño editorial de lujo y un **asistente de varios pasos (6) para planear una cena privada** [E: solo la descripción]                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | **Asistente de solicitud guiado con barra de progreso** (compatible con nuestro flujo de reserva)                                                    | —                                                                                                         | S12     |

Para seguir explorando (no verificado): <https://www.awwwards.com/inspiration_search/food-drink/>.

## 5. Síntesis: cómo evitar "bloque centrado + mucho blanco"

| Recurso                   | Marquet                                                                    | Rossini                                                           | Cómo lo aplicamos [P]                                                                          |
| ------------------------- | -------------------------------------------------------------------------- | ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Ancho útil                | **94 vw**, sin tope; fotos a sangre                                        | `2xl:container` (1536) con 40 px de margen; fotos a 8 px de borde | **96 vw** (margen `clamp(16px, 3vw, 48px)`), tope de 1840 px a ≥ 1920; fondos y fotos a sangre |
| Alineación                | **izquierda** siempre                                                      | centrada en declaraciones                                         | Izquierda por defecto; centrado solo en cierres de una línea y en botones                      |
| Escala tipográfica        | 138 px en 3 líneas                                                         | 142 px en 1–2 líneas                                              | Display 56–140 px (6.3); la palabra/imagen ocupa la altura de la pantalla                      |
| Capas                     | hero fijo + contenido que lo cubre; texto pegajoso con imágenes por detrás | etiquetas verticales, palabra gigante de fondo                    | Texto pegajoso + imagen que pasa; etiqueta vertical en el margen; palabra gigante de fondo     |
| Asimetría                 | 2:3 contra 3:2, columnas 1–5 / 1–4 / 1–10                                  | 6/6 con texto de 384 px; `translate-y-36`                         | Proporciones 4:5 / 3:2 / 1:1 y desfases verticales entre columnas                              |
| Líneas finas              | etiqueta + línea que se dibuja                                             | filetes y corchetes dorados                                       | Filete de 1 px entre cada módulo, con "dibujado" al entrar                                     |
| Aire real entre secciones | **144–201 px**                                                             | **96 px** (40 en móvil)                                           | **56–104 px** (`clamp`), 40–64 px en módulos densos                                            |

**Reglas anti-blanco (checklist [P]):** (1) ninguna sección deja más de un **cuarto de pantalla** sin tipografía, imagen o dato;
(2) cada sección tiene al menos **tres capas** (tipografía + imagen o dato + filete o índice); (3) las columnas extremas no se
dejan vacías: llevan índice, etiqueta vertical o imagen que sangra; (4) los bloques de pocas palabras se **combinan** con una
imagen o un dato, nunca solos; (5) en móvil, sin "pantallas vacías": tipografía a 40–56 px y tarjetas de contenido, no solo
títulos.

## 6. Lenguaje visual propuesto para ChefConnectMX [P]

### 6.1 Concepto: «la campana y la brasa»

El **pin de la marca ya contiene una campana (cloche)**. Convertimos esa forma en el recurso visual central: un **arco** (cúpula
de campana) que enmarca la fotografía principal y que se "levanta" para revelar la escena, igual que el camarero levanta la
campana ante el comensal. El **dorado se usa como brasa o luz de vela** (filetes, numerales, estados activos), nunca como pintura
plana sobre fondos claros. La penumbra cálida (negro y carbón) alterna con el lino (crema) como una sala de restaurante que cambia
de luz.

**Siete principios**

1. **Penumbra cálida y lino.** Secciones que alternan `noche`/`carbón` y `crema`/`hueso`, con cambio por scroll; el dorado como
   luz (filetes, números, foco), no como relleno.
2. **La tipografía es la arquitectura.** Titulares enormes alineados a la izquierda en 2–3 líneas con máscara de revelado; la
   escala llena la pantalla, no el relleno.
3. **Rejilla asimétrica de 12 columnas con margen de índice.** Números y etiquetas en la columna 1, contenido desde la 2; las
   imágenes alternan 4:5, 3:2 y 1:1 en anchos distintos. Nunca una caja centrada con aire alrededor.
4. **El arco como firma.** Máscara del héroe, del retrato de aliado y del cierre; el "levantar la campana" es el gesto de revelado
   de marca (y solo ahí).
5. **Filetes finos como estructura.** Líneas de 1 px que separan módulos y se dibujan al entrar; fichas técnicas con `dl`
   en mayúsculas pequeñas.
6. **Movimiento calmado y con propósito.** Una familia de curvas (`out-expo` + una curva de revelado), 0.9–1.4 s en revelados y
   ≤ 350 ms en interfaz; solo `transform`, `opacity` y `clip-path`; todo se apaga con `prefers-reduced-motion`.
7. **Confianza visible, también en lo premium.** Precio por persona, verificación, pago seguro y políticas son piezas
   tipográficas de primer nivel (no pie de página). **El flujo de reserva y pago es sobrio y rápido**: sin cortinas ni paralaje.

### 6.2 Sistema de rejilla

| Elemento              | Valor propuesto                                                                                                                                        | Referencia                                                                                              |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------- |
| Margen de página      | `--page-margin: clamp(1rem, 3vw, 3rem)` (≈ 43 px a 1440)                                                                                               | Marquet 3 vw [M]                                                                                        |
| Rejilla               | **12 columnas**: `minmax(3.25rem, 1.25fr) repeat(11, minmax(0, 1fr))` desde 1024 px; 8 columnas de 640 a 1023; 4 columnas por debajo de 640            | Marquet: columna 1 = 113.75 px y el resto 91.11 px a 1440 [M] (mismas proporciones que esta definición) |
| Hueco                 | `--grid-gap: clamp(0.75rem, 1.5vw, 1.5rem)` (21.6 px a 1440)                                                                                           | Marquet 1.5 em [M]                                                                                      |
| Ancho máximo          | Sin tope hasta 1920 px; después `max-width: 1840px` centrado. **Fondos y fotos a sangre** (`grid-column: 1 / -1`, sin margen). Medida de texto ≤ 64 ch | Marquet sin tope [M]; Rossini `2xl:container` 1536 [M]                                                  |
| Ritmo entre secciones | `--section-y: clamp(3.5rem, 7vw, 6.5rem)` (**56–104 px**); módulos densos `clamp(2.5rem, 4.5vw, 4rem)`                                                 | Marquet 144–202 px [M]; Rossini 96 px [M] → **más compacto que ambos** (brief del cliente)              |
| Puntos de corte       | 640 · 1024 · 1440 (más contenedores `@container` para tarjetas)                                                                                        | Marquet 479/767/991/1280/1440 [M]; Rossini 640/768/1024/1280/1536 [M]                                   |
| Altura de la home     | **9–12 pantallas** (≈ 8 000–11 000 px a 1440×900)                                                                                                      | Rossini ≈ 11 [M]; Marquet ≈ 29 [M] (demasiado largo para un marketplace)                                |

**Colocaciones tipo (escritorio, columnas de la rejilla de 12):**

| Patrón                           | Colocación                                                                                                                                           |
| -------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| Título de sección                | etiqueta + número en col. 1; título en cols. 2–10 (2–3 líneas); filete que cruza cols. 1–12                                                          |
| Texto + imagen (asimétrico)      | texto cols. 2–5; imagen 4:5 en cols. 7–12, desfasada ≈ 6–10 vw hacia abajo; segunda imagen 3:2 en cols. 2–6 más abajo                                |
| Tarjetas de aliados (destacados) | fila 1: **5 + 3 + 4** columnas; fila 2: **4 + 4 + 4** (alturas distintas por el 4:5 y el 1:1); catálogo completo: cuadrícula regular de 3–4 por fila |
| Ficha (`dl`)                     | etiqueta cols. 2–3, valor cols. 4–7, filete debajo de cada fila                                                                                      |
| Pie                              | título gigante cols. 2–12; enlaces cols. 2–5 / 6–8 / 9–12; legal en fila inferior                                                                    |

### 6.3 Escala tipográfica

**Base de marca: Montserrat** (la sirve `next/font`; archivo variable 100–900, **37.9 KB** en el subconjunto latino [M]). Texto
siempre `rem`; **nunca `vw` puro** (ver 2.4). Todas las cifras son `clamp()` con `rem` + `vw`.

| Token             | `clamp()`                                                | Rango (px) | Valor a 1440 | Peso (Montserrat)   | Interlineado | Tracking     | Uso                                             |
| ----------------- | -------------------------------------------------------- | ---------- | ------------ | ------------------- | ------------ | ------------ | ----------------------------------------------- |
| `--fs-display-xl` | `clamp(2.5rem, 0.9rem + 8.4vw, 8.75rem)`                 | 40 → 140   | **135 px**   | 300–400 (ligero)    | **1.0**      | −0.02 em     | H1 del héroe y de las landings (2–3 líneas)     |
| `--fs-display-l`  | `clamp(2rem, 0.8rem + 5.2vw, 5.75rem)`                   | 32 → 92    | 88 px        | 300–400             | 1.02         | −0.02 em     | H2 de sección                                   |
| `--fs-display-m`  | `clamp(1.625rem, 0.9rem + 2.6vw, 3.25rem)`               | 26 → 52    | 52 px        | 400–500             | 1.1          | −0.015 em    | nombre de aliado, enlaces del menú, pasos       |
| `--fs-title`      | `clamp(1.25rem, 1rem + 0.9vw, 1.75rem)`                  | 20 → 28    | 28 px (tope) | 600                 | 1.25         | −0.01 em     | título de tarjeta                               |
| `--fs-lead`       | `clamp(1.0625rem, 0.98rem + 0.4vw, 1.3125rem)`           | 17 → 21    | 21 px (tope) | 400                 | 1.55         | 0            | subtítulo del héroe, entradillas                |
| `--fs-body`       | `1rem`                                                   | 16         | 16 px        | 400                 | **1.65**     | 0            | texto corrido (Marquet 17 px / Rossini 12.4 px) |
| `--fs-small`      | `0.875rem`                                               | 14         | 14 px        | 400–500             | 1.5          | 0            | metadatos, pie de tarjeta                       |
| `--fs-label`      | `0.75rem`                                                | 12         | 12 px        | **600**, MAYÚSCULAS | 1.3          | **+0.16 em** | etiquetas de sección, `dl`, filtros             |
| `--fs-numeral`    | = `--fs-display-l`, `font-variant-numeric: tabular-nums` | 32 → 92    | 88 px        | 300 (dorado)        | 1            | −0.02 em     | "01 / 02 / 03" en la columna de índice          |

Reglas para español: (1) las **mayúsculas con tilde** (Á, Ó) necesitan interlineado ≥ 1.0 (Marquet usa 0.9 [M] solo porque
sus titulares no llevan tildes); (2) `hyphens: auto; overflow-wrap: anywhere` con `lang="es"` en titulares largos
("gastronómicas", "experiencias"); (3) `text-wrap: balance` en titulares y `pretty` en párrafos; (4) no poner **todo** en minúsculas
(Rossini lo hace [M]): nombres de aliados y topónimos se escriben con su mayúscula.

**Par display opcional (decisión pendiente, no necesaria para lanzar)**

| Opción                                      | Qué es                                                                                                                                                                                                | Peso (woff2 latino, medido)                                            | Cuándo                                            |
| ------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ------------------------------------------------- |
| **A. Solo Montserrat ligero** (por defecto) | Display en Montserrat 300–400 con tracking negativo. Cero peso añadido; coherente con el logotipo y con el sitio actual                                                                               | 0 KB extra                                                             | Lanzamiento y fidelidad máxima de marca           |
| **B. Bodoni Moda + Montserrat**             | Titulares en **Bodoni Moda** (Didone de alto contraste, OFL) con **una palabra en cursiva** por titular, como hace Rossini con _Bodoni Moda 28pt_ [M]. Montserrat sigue para UI, nav, precios y texto | normal **46.3 KB** + cursiva **53.8 KB** (variable 400–700, opsz 6–96) | Si el cliente quiere "alta cocina" más editorial  |
| **C. Cormorant Garamond**                   | Alternativa más suave y ligera                                                                                                                                                                        | normal 37.6 KB + cursiva 39.3 KB                                       | Si Bodoni resulta demasiado frío frente al dorado |

**Justificación de B:** negro + dorado + Montserrat geométrico se lee "moderno y sólido"; un Didone en titulares añade el contraste
"alta cocina" que los referentes de lujo usan (Rossini lo hace con la misma Montserrat). Condiciones: usar solo a ≥ 32 px (los
filetes finos de Bodoni se pierden en tamaños pequeños), nunca en interfaz, precios o formularios, y solo la **redonda** si el peso
preocupa (la cursiva se carga solo donde se use). Con `next/font/google` se autoaloja, igual que Montserrat hoy. **Recomendación:**
construir con A y dejar B como interruptor de tokens (`--font-display`) para probar en el héroe y los títulos de sección.

### 6.4 Paleta ampliada y contrastes (WCAG 2.2, calculados)

Se **mantienen** la escala `brand-50…900`, `ink`, `night`, `charcoal`, `cream`, `line` y `muted` ya definidas en
`src/app/globals.css`; se **añaden** neutros cálidos, superficies sobre oscuro y estados.

| Token                                                  | Hex                                           | Rol                                                                                         |
| ------------------------------------------------------ | --------------------------------------------- | ------------------------------------------------------------------------------------------- |
| `night`                                                | `#0A0A0A`                                     | encabezado, héroe, texto sobre dorado                                                       |
| `charcoal` / `ink`                                     | `#212529`                                     | secciones oscuras, texto principal (ya existe)                                              |
| `graphite` **(nuevo)**                                 | `#2E3338`                                     | tarjetas y paneles sobre carbón                                                             |
| `cream`                                                | `#F6F4EF`                                     | fondo claro (ya existe)                                                                     |
| `bone` **(nuevo)**                                     | `#EDE6D8`                                     | superficie alterna clara                                                                    |
| `line`                                                 | `#E6E0D2`                                     | filetes sobre claro (ya existe); sobre oscuro: `rgba(246,244,239,.16)`                      |
| `stone` **(nuevo)**                                    | `#5C564C`                                     | texto secundario sobre crema/hueso (sustituye a `muted` sobre `bone`)                       |
| `brand-500`                                            | `#B28D42`                                     | **dorado de marca**: relleno de botón con texto negro; texto o filete **solo sobre oscuro** |
| `brand-300`                                            | `#D9BC7B`                                     | filetes y numerales sobre oscuro                                                            |
| `brand-400`                                            | `#C6A15A`                                     | hover del botón dorado; anillo de foco sobre oscuro                                         |
| `brand-700`                                            | `#82652E`                                     | **texto dorado sobre claro**; anillo de foco sobre claro                                    |
| `success` / `warning` / `danger` / `info` **(nuevos)** | `#2F6B4F` / `#9A5B14` / `#A63A2B` / `#34566F` | estados sobre claro; sobre oscuro usar `#8FD0AE` / `#E8B26A` / `#F0907F`                    |

**Contrastes (relación de luminancia, fórmula WCAG; AA texto normal ≥ 4.5, texto grande y elementos de interfaz ≥ 3):**

| Combinación                                                                    | Relación                  | Resultado                             |
| ------------------------------------------------------------------------------ | ------------------------- | ------------------------------------- |
| Negro `#0A0A0A` sobre dorado `#B28D42` (botón primario)                        | **6.39**                  | AA                                    |
| Blanco sobre dorado `#B28D42`                                                  | 3.10                      | solo texto grande / ✗ en texto normal |
| Dorado `#B28D42` sobre carbón `#212529`                                        | 4.98                      | AA                                    |
| Dorado `#B28D42` sobre noche `#0A0A0A`                                         | 6.39                      | AA                                    |
| Dorado `#B28D42` sobre crema `#F6F4EF`                                         | **2.82**                  | **✗ (ni para interfaz)**              |
| Dorado `#B28D42` sobre blanco                                                  | 3.10                      | solo grande / interfaz                |
| `brand-700` `#82652E` sobre crema / blanco                                     | 4.96 / 5.45               | AA                                    |
| `brand-800` `#6A5126` sobre crema                                              | 6.78                      | AA                                    |
| `brand-400` `#C6A15A` sobre carbón / noche                                     | 6.35 / 8.15               | AA / AAA                              |
| `brand-300` `#D9BC7B` sobre carbón / grafito                                   | 8.40 / 6.94               | AAA / AA                              |
| Negro sobre `brand-400` (hover) / `brand-300` / `brand-600` (pulsado)          | 8.15 / 10.78 / 4.95       | AA–AAA                                |
| Carbón sobre crema / hueso                                                     | 14.03 / 12.42             | AAA                                   |
| Noche sobre crema                                                              | 18.01                     | AAA                                   |
| Crema sobre carbón / noche / grafito                                           | 14.03 / 18.01 / 11.60     | AAA                                   |
| Crema al 72 % sobre carbón (texto secundario)                                  | 7.94                      | AAA                                   |
| Crema al 60 % sobre carbón (texto terciario)                                   | 5.97                      | AA                                    |
| `stone` `#5C564C` sobre crema / hueso / blanco                                 | 6.61 / 5.85 / 7.27        | AA                                    |
| `muted` `#666B70` sobre crema / **hueso**                                      | 4.90 / **4.33**           | AA / ✗ (por eso se añade `stone`)     |
| Éxito `#2F6B4F`, aviso `#9A5B14`, error `#A63A2B`, info `#34566F` sobre crema  | 5.73 / 4.92 / 5.86 / 7.06 | AA–AAA                                |
| Blanco sobre éxito `#2F6B4F` / error `#A63A2B`                                 | 6.29 / 6.44               | AA                                    |
| Sobre oscuro: `#8FD0AE` / `#E8B26A` / `#F0907F` sobre carbón                   | 8.67 / 8.09 / 6.61        | AA–AAA                                |
| Referencias: Marquet `#1a1817` sobre `#f0ebe2`; Rossini `#000` sobre `#fdfaf3` | 14.9; 20.1                | AAA                                   |

**Reglas de uso del dorado:** relleno + texto negro (botón); texto o filete dorado **solo sobre `noche`, `carbón` o `grafito`**; sobre
claro, texto en `brand-700` y filetes en `line` o `brand-700` (el `brand-500` no pasa 3:1). El hueso y la crema se diferencian
apenas (1.13:1): **separarlos con un filete**, no solo con el color de fondo.

**Texto sobre fotografía.** Con un velo negro plano, el peor caso (píxel blanco) da crema 3.06 / 3.59 / 4.31 / 5.22 : 1 para
velos de 45 / 50 / 55 / 60 %. Se pide **degradado de `rgba(10,10,10,0)` a `rgba(10,10,10,0.72)` en la zona del texto** (≥ 0.6 donde
caiga texto) y nunca texto sobre foto sin velo.

### 6.5 Tratamiento de imagen

- **Proporciones:** 4:5 (retrato de aliado, tarjeta), 3:2 (plato, escena), 2:3 (vertical editorial), 1:1 (detalle), 21:9
  (banda a sangre). Tres ratios por pantalla como mucho (ritmo de Aman/Marquet).
- **El arco** (`border-radius: 999px 999px 0 0` o `clip-path: inset(… round …)`) se reserva para héroe, retrato del perfil y cierre.
  El resto, esquina recta u **radio ≤ 2 px**; Marquet usa 10 px y 14 em [M], pero un marco más recto se lee más "alta cocina".
- **Color:** gradación cálida de sombras (tono hacia `#1A1714`), contraste moderado, sin filtros pesados; todas las fotos de una
  misma página con el mismo balance.
- **Contenido fotográfico:** manos y platos con luz lateral, fuego/brasas, terrazas y mesas de villa al atardecer, retratos de
  aliados en su cocina (4:5), coctelería en detalle. **Evitar** stock de "sonrisas" y collage genérico (Cookly [E]).
- **Técnica:** `next/image` con AVIF/WebP, `sizes` correcto, `placeholder="blur"` con tinte `night`; héroe ≤ **150 KB** en AVIF a
  2400 px (las muestras AVIF de Marquet pesan 40–143 KB [M]); marcos con `aspect-ratio` para CLS 0; paralaje sobre una imagen
  interior 118–120 % más alta que su marco. Las 3 fotos de portada actuales pesan 368–854 KB en JPG ([02b](02b-content-inventory.md)).
- **Video (opcional):** bucle mudo ≤ 2 MB con `poster` (Rossini: 2.18 MB [M]); solo en ≥ 1024 px y sin `prefers-reduced-motion`.

### 6.6 Componentes clave (layout concreto)

**Header y menú superpuesto**

- _Escritorio:_ 3 columnas `1fr auto 1fr` (patrón Rossini [M]). Izquierda: **Chefs · Mixólogos · Sommeliers** (13 px, 600, tracking
  0.08 em, subrayado que se dibuja). Centro: logotipo blanco de `public/brand/logo.png` (600×207; mostrar a 120–148 px). Derecha:
  `ES | EN`, "Quiero ser aliado" (enlace) y botón **"Menú"** con icono de 2 líneas que se vuelve ✕.
- Transparente sobre el héroe; al pasar los 80 px pasa a `noche` sólido y **se contrae de 96 a 72 px** (300 ms, `ease-ui`); se
  **oculta al bajar y reaparece al subir** (400 ms); **invierte su color** sobre secciones claras (transición de color 400 ms).
  La barra dorada "Experiencias culinarias únicas" se conserva como franja de 32 px (hoy en `nav.announce`).
- _Menú superpuesto:_ panel a pantalla completa en `noche` con filete dorado; enlaces en `--fs-display-m` (Chefs, Mixólogos,
  Sommeliers, Zonas, Ocasiones, Cómo funciona, Quiero ser aliado); a la derecha, imagen en arco que cambia al pasar el cursor
  (en Marquet el menú usa una cortina de ancho completo [M]); fila inferior con contacto, `ES | EN` y redes. Cascada de enlaces
  con máscara. Cierra con Esc, atrapa el foco y marca `aria-expanded`.
- _Móvil:_ barra de 64 px con logotipo y "Menú"; mismo panel con enlaces a 40 px.

**Héroe «campana»** (inspirado en la píldora de Marquet [M]; la forma de arco es nuestra)

- Contenedor `100svh` (mín. 640 px), fondo `noche` con textura de grano al 4–6 %. Eyebrow: "Bahía de Banderas · Puerto Vallarta"
  (`--fs-label`, dorado). **H1** en `--fs-display-xl`, 3 líneas con máscara, cols. 2–9 (texto actual del sitio: "Un chef, un
  mixólogo o un sommelier en tu casa o villa"). Subtítulo en `--fs-lead` (≤ 46 ch). Dos acciones: botón dorado (texto negro) y enlace
  con subrayado que se dibuja.
- **Imagen en arco** en cols. 8–12 (≈ 560 px de ancho a 1440; alto `min(80svh, 740px)`; proporción 3:4), con degradado a la izquierda
  para el texto que se superpone una columna. En ≥ 1024 px y sin movimiento reducido: contenedor de **160 svh con la imagen
  `sticky`**; el arco se abre con el scroll hasta cubrir la pantalla (`clip-path` interpolado, 0 → 70 % del recorrido) mientras
  el H1 sube y se apaga (0 → 35 %). Inicio sugerido: `inset(12svh 6vw 10svh 62vw round 14vw 14vw 0 0)`; fin: `inset(0)`.
  En móvil: arco estático encima del H1 y sin sticky.
- Franja inferior con tres hechos separados por filetes (copia ya existente: aliados verificados · precio fijo por persona · pago
  seguro con Mercado Pago) y, debajo, una lista continua de zonas (dinámica, ya existe en el catálogo).

**Tarjeta de aliado**

- Imagen **4:5** de esquinas rectas con segunda foto en hover (fundido de 600 ms). Debajo: etiqueta `TIPO · ZONA` (`--fs-label`),
  **nombre** en `--fs-display-m` (26–52 px, una o dos líneas), línea de precio "desde $X MXN por persona" (cifra tabular),
  valoración y "Verificado" con icono. Sin caja ni sombra: **filete inferior** y área de enlace completa.
- Hover/foco: zoom 1 → 1.06 en 900 ms `out-expo`; la flecha de "Ver perfil" se llena de dorado; anillo de foco de 2 px.
- Al abrir el perfil: **morfismo de elemento compartido** de la foto de la tarjeta al héroe del perfil
  (`<ViewTransition name={…}>`, ver 6.7). Destacados de la home en filas **5 + 3 + 4** / **4 + 4 + 4**; en móvil, riel
  horizontal con `scroll-snap` que sangra por la derecha (patrón Rossini [M]).

**Galería del perfil**

- Riel horizontal con `scroll-snap-x`, primera diapositiva a doble ancho, que sangra por la derecha; contador "03 / 12" en
  numerales. Alternativa en escritorio: composición de 12 columnas con spans **7/5, 4/4/4, 5/7** y tres proporciones.
- Visor ampliado con foco atrapado y morfismo desde la miniatura; flechas por teclado; leyenda del plato. Carga `lazy` salvo la
  primera; **mínimo 6 fotos de ≥ 1600 px por aliado** (ver brecha en 02b).

**«Cómo funciona» editorial** (sección oscura)

- Texto pegajoso + imágenes que pasan (patrón Marquet [M]). Columna 1: numeral dorado `01 / 02 / 03`; cols. 2–6: título en
  `--fs-display-m` y párrafo (pasos actuales de la aplicación: elegir aliado → enviar solicitud → pagar y disfrutar); cols. 8–12:
  panel de imagen `sticky` que cambia por paso (fundido 700 ms). Filete vertical de progreso a la izquierda que crece con el scroll.
  En móvil: pasos apilados, imagen en línea.
- Los pasos del sitio actual (personalizar solicitud, recibir propuestas, comunicarse con el aliado) deben **alinearse** con los de la
  aplicación; ver 02b.

**Testimonios** (solo con reseñas reales; no inventar)

- Lista con filetes: cada fila muestra "nombre · ciudad" en `--fs-display-m` y, al pasar el cursor o recibir foco, la cita en
  `--fs-lead` con un retrato en arco (revelado de 700 ms). En táctil se muestra la cita siempre. **Estado vacío:** bloque de
  garantías (verificación, precio fijo, pago seguro, política de cancelación) en lugar de testimonios.

**Pie**

- Mínimo `70svh`; título gigante de cierre (`--fs-display-l` o `-xl`) con el botón dorado, 3 columnas de enlaces con filetes,
  formulario de boletín de **líneas subrayadas** (patrón Marquet [M]) y fila legal. Palabra gigante en contorno (decorativa,
  `aria-hidden`) que deriva con el scroll (patrón Rossini [M]).

**Home propuesta (orden y densidad)**

| #   | Sección                            | Contenido existente (ver 02b)                      | Rejilla / capa                                                                                           |
| --- | ---------------------------------- | -------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| 1   | Héroe «campana»                    | eyebrow, H1, subtítulo, 2 CTAs, 3 garantías, zonas | texto 2–9 + arco 8–12 (se solapan), franja de garantías                                                  |
| 2   | Declaración de marca               | propuesta de valor del sitio actual                | texto grande a la izquierda en cols. 2–11, relleno palabra a palabra con el scroll; cifras en cols. 9–12 |
| 3   | Tipos de aliado                    | Chefs · Mixólogos · Sommeliers                     | 3 paneles verticales a sangre de 80 svh que se expanden al pasar el cursor (acordeón de paneles, 700 ms) |
| 4   | Aliados destacados                 | `featured` del catálogo                            | etiqueta + filete, tarjetas 5 + 3 + 4                                                                    |
| 5   | Cómo funciona (oscuro)             | 3 pasos                                            | texto pegajoso + imagen                                                                                  |
| 6   | Ocasiones                          | 6 ocasiones de la aplicación                       | lista numerada con filetes; imagen en arco que sigue al foco                                             |
| 7   | Zonas                              | zonas del catálogo                                 | lista continua grande con filetes (sin mapa obligatorio)                                                 |
| 8   | Confianza y preguntas              | garantías, política de cancelación, FAQ            | 3 pilares + acordeón de FAQ en cols. 6–12 (contenido por escribir)                                       |
| 9   | Historias de aliados / testimonios | por crear                                          | lista con filetes (estado vacío: garantías)                                                              |
| 10  | Invitación a aliados               | "Quiero ser aliado"                                | 6 + 6: texto y retrato en arco                                                                           |
| 11  | Pie gigante                        | contacto, legales                                  | título 2–12, enlaces, boletín                                                                            |

**Otros elementos mínimos:** _botón primario_ píldora (alto ≥ 48 px) en dorado con texto negro, relleno que barre de izquierda a
derecha al pasar el cursor (350 ms); _secundario_ con contorno de 1 px; _campos_ de marketing de líneas subrayadas (Marquet [M]) y
**campos con caja y etiqueta visible en reserva y pago**; _chips de filtro_ con contorno fino; **sin cursor personalizado** (ni
Marquet ni Rossini lo usan [M]; el coste en foco, táctil y accesibilidad supera al beneficio).

### 6.7 Especificación de movimiento

**Tokens**

```css
--ease-out-expo: cubic-bezier(0.19, 1, 0.22, 1); /* [M] Marquet / Webflow ease-out-expo */
--ease-reveal: cubic-bezier(0.21, 0.54, 0.3, 0.78); /* [M] Rossini, títulos */
--ease-ui: cubic-bezier(0.4, 0, 0.2, 1); /* [M] Rossini / Tailwind por defecto */
--ease-quart: cubic-bezier(0.165, 0.84, 0.44, 1); /* [M] Marquet, botones */
--ease-in-out: cubic-bezier(
  0.83,
  0,
  0.17,
  1
); /* [P] easeInOutQuint estándar: cortinas y clip-path de ida y vuelta */
--dur-fast: 200ms;
--dur-ui: 350ms;
--dur-reveal: 1000ms;
--dur-slow: 1400ms;
--stagger: 80ms;
```

**Tabla (efecto → duración → easing → disparador → fallback `prefers-reduced-motion`)**

| #   | Efecto                                                                                                                                                 | Duración                                                                                                      | Easing                            | Disparador                                                                                                                            | Fallback con movimiento reducido        | Referencia medida                                                         |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------- | --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------- | ------------------------------------------------------------------------- |
| 1   | Intro del héroe: líneas del H1 suben dentro de máscara (`y 105 % → 0`), eyebrow y CTAs `y 24 px → 0` con `opacity`, arco `clip-path` y escala 1.12 → 1 | líneas 1100 ms; arco 1400 ms; total ≤ 1.6 s                                                                   | `out-expo`                        | tras `document.fonts.ready` y decodificar la imagen del héroe; **solo en la primera visita de la sesión** para los elementos de marco | estado final inmediato                  | Marquet: letras 1200 ms con +100 ms de cascada [M]                        |
| 2   | Héroe «campana» (scrub): el arco se abre a pantalla completa                                                                                           | ligado al scroll (suavizado ≈ 0.6–0.8 s)                                                                      | lineal con suavizado              | scroll en ≥ 1024 px, puntero fino                                                                                                     | arco estático, sin `sticky`             | Marquet: píldora 27×38 em → 100 em al 65 % [M]; GSAP `scrub 0.8` [M]      |
| 3   | Revelado de títulos (líneas con máscara, `y 105 % → 0`)                                                                                                | 1100 ms; cascada 80 ms por línea                                                                              | `out-expo`                        | `IntersectionObserver` (`rootMargin: 0 0 -15% 0`), una vez                                                                            | visibles                                | Marquet 2000 ms `outExpo` [M]; Rossini 1100 ms [M]                        |
| 4   | Revelado de bloques (`y 24 px → 0`, `opacity`)                                                                                                         | 900 ms (opacidad 700 ms); cascada 80 ms en cuadrículas                                                        | `ease-reveal`                     | `IntersectionObserver`, una vez                                                                                                       | solo opacidad en 200 ms, o nada         | Rossini 0.5 s `y 20 px` y 1.1 s en títulos [M]                            |
| 5   | Filete que se dibuja (`scaleX 0 → 1`, origen izquierdo)                                                                                                | 1400 ms                                                                                                       | `out-expo`                        | `IntersectionObserver`                                                                                                                | visible                                 | Marquet 2000 ms [M]; Rossini 0.5 s [M]                                    |
| 6   | Imagen: máscara + escala (`clip-path: inset(100 % 0 0 0) → inset(0)`; imagen 1.18 → 1)                                                                 | máscara 1200 ms; escala 1600 ms                                                                               | `out-expo`                        | `IntersectionObserver`                                                                                                                | visible                                 | Marquet imagen 1.05 → 1 en 4 s [M]                                        |
| 7   | Paralaje de imagen (`translateY` ±8 % del marco)                                                                                                       | ligado al scroll                                                                                              | lineal                            | scroll, solo ≥ 1024 px y puntero fino                                                                                                 | desactivado                             | Marquet −20 % → 0 con smoothing 90 [M]; Rossini 150 px [M]                |
| 8   | Zoom de imagen al pasar el cursor (1 → 1.06)                                                                                                           | entrada 900 ms · salida 600 ms                                                                                | `out-expo`                        | `:hover`, `:focus-visible`                                                                                                            | sin escala; el borde cambia de color    | Marquet 1 → 1.1 en 1000 / 700 ms [M]                                      |
| 9   | Segunda foto de la tarjeta (fundido)                                                                                                                   | 600 ms                                                                                                        | `ease-ui`                         | `:hover`, `:focus-visible`                                                                                                            | sin cambio                              | Rossini ±20 % en 1 s [M]                                                  |
| 10  | Botón primario: relleno que barre (`::before scaleX 0 → 1`)                                                                                            | 350 ms (color 300 ms); pulsado `scale .98` en 120 ms                                                          | `ease-quart`                      | `:hover`, `:focus-visible`                                                                                                            | cambio de color instantáneo             | Marquet 0.3 s [M]                                                         |
| 11  | Subrayado de enlace (`scaleX`, entra izq., sale der.)                                                                                                  | entrada 600 ms · salida 400 ms                                                                                | `out-expo`                        | `:hover`, `:focus-visible`                                                                                                            | subrayado instantáneo                   | Marquet 800 ms [M]                                                        |
| 12  | Header: contraer 96 → 72 px; ocultar/mostrar; inversión de color                                                                                       | 300 ms contraer; 400 ms ocultar/mostrar y color                                                               | `ease-ui`                         | scroll (centinela con `IntersectionObserver`)                                                                                         | cambios instantáneos                    | Rossini 300 ms [M]                                                        |
| 13  | Menú superpuesto: panel `clip-path inset(0 0 100 % 0) → inset(0)`; enlaces `y 110 % → 0`; ✕ del botón; pie                                             | panel 800 ms; enlaces 900 ms con cascada 70 ms desde 250 ms; pie 500 ms desde 700 ms; ✕ 500 ms; cierre 500 ms | `out-expo` (cierre `ease-in-out`) | clic / Enter en "Menú"; Esc para cerrar                                                                                               | fundido de 150 ms, sin cascada          | Marquet panel 1000 ms, enlaces 1000 ms con +100 ms, ✕ 600 ms [M]          |
| 14  | Alternancia claro ↔ oscuro entre secciones                                                                                                             | 700 ms (discreta); opcional: interpolada en ≈ 8 % del recorrido                                               | `ease-ui`                         | `IntersectionObserver` o progreso de scroll                                                                                           | cambio instantáneo                      | Marquet interpolación por scroll en ≈ 8 % [M]                             |
| 15  | «Cómo funciona»: paso activo, imagen cruza, filete de progreso                                                                                         | imagen 700 ms; filete ligado al scroll                                                                        | `ease-ui`                         | paso en el centro del viewport                                                                                                        | pasos apilados y visibles, sin `sticky` | Marquet texto pegajoso [M]                                                |
| 16  | Carrusel / galería: desplazamiento con flechas; tarjetas entran                                                                                        | 700 ms; cascada 80 ms                                                                                         | `ease-ui`                         | clic, arrastre, teclado                                                                                                               | `scroll-snap` nativo sin animación      | Rossini 1000 ms, cascada 200 ms [M]                                       |
| 17  | Palabra gigante a la deriva (`translateX`)                                                                                                             | ligado al scroll                                                                                              | lineal                            | scroll, solo ≥ 1024 px                                                                                                                | estática                                | Rossini [M]                                                               |
| 18  | Fila de testimonio: texto que gira, retrato en arco                                                                                                    | 600–700 ms                                                                                                    | `out-expo`                        | `:hover`, `:focus-visible` (en táctil, siempre abierto)                                                                               | cita siempre visible                    | Marquet 700–800 ms [M]                                                    |
| 19  | **Transición de página** (`<ViewTransition>`): fundido + deslizamiento de 24 px; **morfismo** tarjeta → héroe del perfil                               | 400–500 ms; morfismo 700 ms                                                                                   | `ease-ui`; morfismo `ease-in-out` | navegación con `<Link>` / `router.push()`                                                                                             | sin animación                           | Marquet: cortina de 1000 ms + espera de 1 s [M] (**no copiar la espera**) |
| 20  | Desplazamiento suave (Lenis)                                                                                                                           | `duration: 1.1`                                                                                               | expo-out de Lenis                 | rueda del ratón; **no en táctil**, ni en reserva, pago o paneles                                                                      | desactivado (scroll nativo)             | Marquet `duration: 1.2`, `smoothTouch: false` [M]                         |
| 21  | Aviso `?ok=` / `?error=` (Flash)                                                                                                                       | 250 ms                                                                                                        | `ease-ui`                         | carga de página                                                                                                                       | aparece sin movimiento                  | — [P]                                                                     |

**Detalles de transición de página (Next.js 16.5).** La guía de la versión instalada
(`node_modules/next/dist/docs/app/guides/view-transitions.md`) indica que `<ViewTransition>` de React 19.3 funciona **en App Router
sin configuración**, que las navegaciones con `<Link>`/`router.push()` activan las animaciones y que **no se activan con el historial
del navegador**; requiere Chromium 125+ o Safari/Firefox recientes y, sin soporte, la aplicación funciona igual sin animar. El
morfismo de la foto de la tarjeta al héroe del perfil solo se forma si la página destino está precargada; en otro caso la
imagen usa la animación de entrada. **Regla:** sin cortinas de color ni paralaje en `/bookings`, reserva, pago ni paneles
(Marquet usa 1 s de cortina en todo [M]).

**`prefers-reduced-motion` (patrón único).**

```css
@media (prefers-reduced-motion: reduce) {
  *,
  *::before,
  *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
    scroll-behavior: auto !important;
  }
  ::view-transition-group(*),
  ::view-transition-old(*),
  ::view-transition-new(*) {
    animation: none !important;
  }
}
```

En JS: no crear la instancia de Lenis; `MotionConfig reducedMotion="user"` y `useReducedMotion()` en los efectos por scroll; el video
no arranca y se muestra el `poster`. Los efectos solo con **puntero fino y ≥ 1024 px** (parallax, scrub, palabra gigante, hover
de testimonios) tampoco corren en táctil. Ni Marquet ni Rossini hacen nada de esto [M].

**Librerías recomendadas y peso (gzip)**

| Pieza                                              | Peso gzip                                                | Estado                                       | Notas                                                                                                                          |
| -------------------------------------------------- | -------------------------------------------------------- | -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| CSS + `IntersectionObserver` propio (`<Reveal>`)   | ≈ 1 KB                                                   | [E]                                          | Cubre ≈ 80 % de los efectos (3, 4, 5, 6, 8–11, 14, 21); es el enfoque de Rossini [M]                                           |
| **Motion** (`motion/react`) con `LazyMotion` + `m` | ≈ **5 KB** iniciales, ≈ 33 KB con el componente completo | [D] motion.dev/docs/react-reduce-bundle-size | Para héroe, menú y efectos por scroll (`useScroll`, `useTransform`); el paquete UMD completo pesa 70.1 KB gzip [M] (no usarlo) |
| **Lenis 1.3.30** (opcional)                        | **6.3 KB** (`lenis.min.js`, 22.3 KB sin comprimir)       | [M]                                          | Marquet usa 0.2.28 de 4.1 KB [M]; hay que respetar las reglas de la fila 20                                                    |
| `<ViewTransition>` de React 19.3                   | 0 KB                                                     | [D] Next docs                                | Transiciones de página y morfismo                                                                                              |
| _Alternativa:_ GSAP 3.15.0 + ScrollTrigger         | 28.3 + 18.0 = **46.3 KB**                                | [M]                                          | Solo si se quieren líneas de tiempo fijadas como la sección horizontal de Marquet (licencia "Standard 'no charge'" según npm)  |
| _No recomendado:_ Swiper                           | 50.9 KB (chunk `swiper-vue` de Rossini [M])              | [M]                                          | Usar `scroll-snap` CSS o **Embla** (7.2 KB en UMD [M])                                                                         |

**Presupuesto:** capa de movimiento **≤ 25 KB gzip** en la primera carga (≈ 5 KB de Motion + funciones de `domAnimation` aún sin medir
[E] + 6.3 KB de Lenis); medir con `next build` antes de fijar. Referencias a batir: Marquet ≈ 224 KB y Rossini ≈ 237 KB de JS [M].

**Integración con Next.js.** Los efectos son componentes de cliente aislados; las páginas siguen renderizadas en servidor. El estado
inicial oculto de los reveals solo se aplica si una clase `js-motion` en `<html>` (puesta por un script en línea) está presente, para que
quien no tenga JS vea el contenido. Solo `transform`, `opacity` y `clip-path`; **sin animar `width`/`height`** (Marquet anima `width`
en las cortinas [M]); `will-change` solo durante la animación.

### 6.8 Presupuestos de rendimiento y accesibilidad

- **Rendimiento:** LCP ≤ 2.5 s (imagen del héroe con `priority`), CLS ≤ 0.05 (marcos con `aspect-ratio`), INP ≤ 200 ms; JS de movimiento
  ≤ 25 KB gzip; vídeo ≤ 2 MB y solo en escritorio.
- **Accesibilidad (WCAG 2.2 AA):** texto de cuerpo ≥ 16 px (Rossini 12.4 px ✗ [M]); tamaños en `rem`; contrastes de 6.4; anillo de foco
  visible (`brand-400` sobre oscuro, `brand-700` sobre claro); objetivos táctiles ≥ 44 px; contenido solo-hover disponible también con foco
  y toque; carruseles operables por teclado; menú superpuesto con foco atrapado y `aria-expanded`; etiquetas verticales y palabra gigante
  `aria-hidden`; sin texto dentro de imágenes; `lang` por idioma; `prefers-reduced-motion` según 6.7.

### 6.9 Decisiones abiertas, riesgos y orden sugerido

**Decisiones para el cliente**

1. ¿Par display (opción B/C de 6.3) o solo Montserrat ligero (A)?
2. **Fotografía propia**: es el principal cuello de botella (el sitio actual tiene 3 portadas y 1 retrato utilizables; ver 02b). ¿Sesión
   de fotos y plantilla de galería mínima para aliados?
3. ¿Video corto de portada?
4. ¿Cuánto control de scroll se tolera (Lenis, héroe de 160 svh)? Puede dejarse solo en la home.
5. ¿Alternancia oscuro/claro o dominante oscura?

**Riesgos:** (1) con pocas fotos, el diseño editorial se vacía; (2) sobrecoste de JS si se añaden GSAP y Lenis a la vez; (3) morfismo
de vistas depende de precarga y soporte del navegador; (4) un héroe con `sticky` mal resuelto en iOS (comprobar con `svh`/`dvh`);
(5) todos los textos nuevos necesitan `messages/es.json` y `messages/en.json`.

**Orden de implementación sugerido**

| Ola | Entregable                                                                                                                       |
| --- | -------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Tokens (color, tipografía, espacio, easing) en `globals.css`; rejilla de 12 columnas; `<Reveal>`; header + menú superpuesto; pie |
| 2   | Héroe «campana», declaración, aliados destacados, «Cómo funciona», ocasiones y zonas                                             |
| 3   | Catálogo, perfil (galería, ficha `dl`, morfismo), landings por zona/ocasión; transiciones de página                              |
| 4   | Lenis opcional, palabra gigante, testimonios, preloader; auditoría de `prefers-reduced-motion`, Lighthouse y presupuestos        |

### 6.10 Anti-patrones observados que NO se copian

- Retraso artificial de navegación y recarga en `pageshow` (Marquet [M]).
- `console.log` en cada evento de scroll (Marquet [M]).
- Tamaños de letra solo en `vw` (Marquet [M]) y cuerpo de 12.4 px (Rossini [M]).
- Titulares todo en minúsculas y bloques centrados casi vacíos (Rossini [M]).
- Efectos solo en escritorio sin alternativa táctil para el contenido (los testimonios de Marquet [M]).
- Animar `width` o `height` (Marquet [M]) y escuchar `scroll` sin `requestAnimationFrame` ni `passive` (Rossini [M]).
- Banner modal de cookies sobre el héroe (Rossini [M]): aquí, banner inferior no bloqueante (la aplicación ya tiene consentimiento).

## 7. Fuentes

| Id  | URL                                                                                                                                                                                                                                                                                                                                                                                                                                                                    | Qué se leyó                                                                                               |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| S1  | <https://www.marquet.nyc/>; CSS `https://cdn.prod.website-files.com/67b77167515aa1b498a153d8/css/marquet-gourmet.webflow.shared.5c004ec8c.min.css`; JS `…/js/webflow.3d452c89.c63543c49b13befc.js`, `…/js/webflow.schunk.a3c5ea3df91508eb.js`, `…/js/webflow.schunk.36b8fb49256177c8.js`; GSAP `https://cdn.prod.website-files.com/gsap/3.15.0/gsap.min.js` y `ScrollTrigger.min.js`; Lenis `https://cdn.jsdelivr.net/gh/studio-freight/lenis@0.2.28/bundled/lenis.js` | HTML, CSS, scripts en línea, datos de interacciones IX2/IX3, estilos computados (1440 y 375 px), capturas |
| S2  | <https://rossinicaviar.com/>; CSS `/_nuxt/entry.b4181480.css`, `/_nuxt/swiper-vue.78ee92f5.css`; JS `/_nuxt/entry.399e8780.js`, `/_nuxt/checkmateSingle.67f582cf.js`, `/_nuxt/swiper-vue.41f3906a.js`, `/_nuxt/SiteFooter.56b70b7d.js`; video `https://rossinicaviar.com/wp-content/uploads/2023/06/Jacob-very-short-v3-compressed.mp4` (solo cabecera HTTP)                                                                                                           | HTML, CSS, JS (lógica de revelado, paralaje, deriva), estilos computados en 1440 px, capturas             |
| S3  | <https://www.elevenmadisonpark.com/>                                                                                                                                                                                                                                                                                                                                                                                                                                   | HTML (fuentes) y resumen de contenido                                                                     |
| S4  | <https://www.aman.com/>                                                                                                                                                                                                                                                                                                                                                                                                                                                | Resumen de estructura                                                                                     |
| S5  | <https://www.noma.dk/>                                                                                                                                                                                                                                                                                                                                                                                                                                                 | Resumen de estructura y HTML                                                                              |
| S6  | <https://www.takeachef.com/en-us>                                                                                                                                                                                                                                                                                                                                                                                                                                      | Resumen de estructura, HTML (fuentes)                                                                     |
| S7  | <https://takeachef.com/en-us/services/luxury-private-chef>                                                                                                                                                                                                                                                                                                                                                                                                             | Resumen de estructura, pasos, cifras y políticas                                                          |
| S8  | <https://www.mrandmrssmith.com/>                                                                                                                                                                                                                                                                                                                                                                                                                                       | Resumen de estructura                                                                                     |
| S9  | <https://webflow.com/made-in-webflow/website/restaurantsin>                                                                                                                                                                                                                                                                                                                                                                                                            | Ficha: Webflow Interactions, GSAP, Lenis                                                                  |
| S10 | Resultado de búsqueda sobre Ronin (<https://webflow.com/made-in-webflow/website/ronin-81ecc6>)                                                                                                                                                                                                                                                                                                                                                                         | Resumen del buscador (no verificado en el sitio)                                                          |
| S11 | <https://www.cookly.me/>                                                                                                                                                                                                                                                                                                                                                                                                                                               | HTML (fuentes y color)                                                                                    |
| S12 | <https://www.framer.com/community/marketplace/templates/maison-noir/>, <https://www.framer.com/marketplace/templates/served/>                                                                                                                                                                                                                                                                                                                                          | Resumen del buscador de las fichas                                                                        |
| D1  | <https://motion.dev/docs/react-reduce-bundle-size>                                                                                                                                                                                                                                                                                                                                                                                                                     | Pesos de Motion (3.3 KB mini, 23 KB híbrido, ≈ 5 KB `m`, ≈ 33 KB completo)                                |
| D2  | `node_modules/next/dist/docs/app/guides/view-transitions.md` (Next 16.5.0 instalado)                                                                                                                                                                                                                                                                                                                                                                                   | Soporte de `<ViewTransition>` en App Router                                                               |
| D3  | `https://cdn.jsdelivr.net/npm/lenis/dist/lenis.min.js` (1.3.30), `https://cdn.jsdelivr.net/npm/motion/dist/motion.js` (15.0.1), `https://cdn.jsdelivr.net/npm/embla-carousel/embla-carousel.umd.js` (8.6.0); registro npm para versiones y licencia de GSAP                                                                                                                                                                                                            | Pesos medidos con `gzip -9` local (los reales con Brotli serán algo menores)                              |
| D4  | Fuentes de Google Fonts (`fonts.googleapis.com/css2?...`), solo cabeceras HTTP del subconjunto latino                                                                                                                                                                                                                                                                                                                                                                  | Pesos de Montserrat, Bodoni Moda, Cormorant Garamond                                                      |
