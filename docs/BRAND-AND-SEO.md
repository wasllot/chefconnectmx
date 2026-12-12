# Marca y SEO

La identidad de la aplicación sale del sitio actual (<https://chefconnectmx.com>, WordPress + Elementor), revisado el 7 de
diciembre de 2026. Aquí quedan los valores que se tomaron, dónde viven en el código y lo que encontré en el sitio actual que
conviene corregir.

## Identidad aplicada

| Elemento    | Valor                                                                                                             | Dónde                                                    |
| ----------- | ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| Dorado      | `#B28D42` (botones, enlaces del menú, detalles). Escala `brand-50…900` alrededor de ese tono                      | `src/app/globals.css` (`@theme`)                         |
| Negro       | `#000` en el encabezado; `#0A0A0A` como texto sobre dorado                                                        | `site-header.tsx`, token `night`                         |
| Carbón      | `#212529` en la portada, las landings y el pie de página                                                          | token `charcoal`, `ui.hero`                              |
| Fondo claro | `#F6F4EF` (cálido, para que las tarjetas blancas se distingan)                                                    | token `cream`                                            |
| Tipografía  | Montserrat (600/700 en títulos, 400 en texto), igual que el sitio actual; la sirve Next, no el navegador a Google | `src/app/[locale]/layout.tsx`                            |
| Logotipo    | `chef-connect-mexico-logo.png` (blanco sobre transparente, 600×207) y pin dorado, copiados del sitio actual       | `public/brand/logo.png`, `public/brand/pin.png`          |
| Iconos      | Pin dorado en pestaña (transparente) y en iOS (fondo negro)                                                       | `src/app/icon.png`, `src/app/apple-icon.png`             |
| Compartir   | Imagen 1200×630 con el logotipo sobre carbón                                                                      | `public/brand/og.png`, `openGraphFor()` en `web/site.ts` |
| Lema        | "Experiencias culinarias únicas" / "Unique Culinary Experiences" en la barra dorada superior                      | `messages/*.json` (`nav.announce`)                       |

- **El texto sobre dorado va en negro.** El blanco sobre `#B28D42` tiene contraste ≈ 3:1 (por debajo del mínimo de 4.5:1); el
  negro (`#0A0A0A`) da ≈ 6.4:1. Por eso `ui.buttonPrimary` es dorado con texto negro, como el botón "Registration application" del sitio actual.
- El menú copia la estructura de "Our Chefs / Our Mixologists": **Chefs · Mixólogos · Sommeliers** (catálogo filtrado por tipo).
- El logotipo es un PNG de 600 px: se ve bien hasta ~2× en el encabezado. Si se consigue el archivo vectorial (SVG), conviene
  reemplazarlo; no lo encontré en el sitio.
- Fotografía: las cuatro fotos del sitio actual están en `public/photos/` (sus EXIF las acreditan a maxgurov.com: **confirmar la
  licencia**) y, por petición del cliente, el resto de los lugares usa fotos de stock de Unsplash (licencia de Unsplash, uso
  comercial sin atribución obligatoria). Registro, punto focal y mapas por zona, ocasión y oficio en
  `src/components/site/photos.ts`; autor y enlace de cada foto en `public/photos/CREDITS.md`. Cuando haya fotografía propia de
  aliados o eventos reales, basta cambiar la clave en ese registro.

## SEO de la aplicación

Ya hecho: URL canónica y `hreflang` por página, `x-default`, sitemap (con zonas y ocasiones), `robots`, datos estructurados
(`Service` en cada perfil, `Organization` en todo el sitio), Open Graph y Twitter Card con imagen de marca (`openGraphFor`
conserva nombre del sitio, idioma e imagen en cada página), `theme-color`, manifiesto web e iconos, landings por zona y ocasión.

## Lo que encontré en el sitio actual (WordPress) y conviene corregir

Esto está fuera de este repositorio. Es la lista para quien administre el sitio.

1. 🔴 **La portada tiene `<meta name="robots" content="noindex, nofollow">`.** Con esa etiqueta Google no indexa el sitio aunque
   `robots.txt` lo permita (`Disallow:` vacío). Suele deberse a "Disuadir a los motores de búsqueda de indexar este sitio" en
   Ajustes → Lectura, o a un ajuste de Yoast por página. Hay que quitarla antes de invertir en SEO o anuncios.
2. 🔴 **No hay meta descripción** en la portada; el resumen que Google y las redes toman es el texto del formulario ("Welcome to
   ChefConnectMX Transform your special moments… chefconnectmx@gmail.com +52 322…").
3. 🟠 **Título genérico**: "Home - ChefconnectMX". Mejor "ChefConnectMX · Chefs, mixólogos y sommeliers privados en Bahía de
   Banderas" (el que usa la aplicación). Además la marca aparece como "ChefconnectMX" en el título y como "ChefConnectMX" en los
   encabezados: conviene unificar.
4. 🟠 **Sin etiqueta canónica ni `hreflang`, y sin versiones reales en español.** El sitio está en inglés y traduce con el
   complemento GTranslate mediante JavaScript (`/es/` responde 404): Google no ve páginas en español. La aplicación sí tiene
   `/es` y `/en` como URL propias.
5. 🟠 **Imagen para compartir de 160×167 px** (`chefconnect-pin.png`): las redes la muestran minúscula o la descartan. Usar una de
   1200×630 (la de `public/brand/og.png` sirve).
6. 🟠 **Contenido de relleno publicado y en el sitemap**: tres entradas del blog con "Lorem ipsum" y las entradas de ejemplo de
   WordPress (`fashion-handphone-2`, `post-format-standard`, `never-run-out-of-your-favourites`) aparecen en `post-sitemap.xml`.
   Hay que borrarlas o redactarlas.
7. 🟠 **El sitemap lista páginas utilitarias** (`/login/`, `/login-2/`, `/logout/`, `/cart/`, `/checkout/`, `/cancel-payment/`,
   `/cancel-appointment/`, `/password-reset/`, `/account/`, `/user/`, `/members/`…): no deben indexarse. Además el HTML de la
   portada incluye los enlaces del menú de un miembro de prueba (`/miembros/<usuario>/profile/edit…`), visibles para quien lo rastree.
8. 🟡 **No detecté Google Analytics, Meta Pixel ni Google Ads** en el HTML de la portada. La aplicación los trae listos (solo con
   consentimiento); en el sitio actual habría que instalarlos si se quiere medir esa parte del embudo.
9. 🟡 **Datos de contacto distintos entre sí**: en la portada aparecen `chefconnectmx@gmail.com`, `+52 322 274 0616` y `(55) 7853
3785`; la aplicación usa `ayuda@chefconnectmx.com` (`SUPPORT_EMAIL`) y un número de WhatsApp por variable de entorno
   (`WHATSAPP_NUMBER`). Hay que decidir cuáles son los oficiales y usar los mismos en ambos sitios.
10. 🟡 La aplicación irá en un subdominio (`app.chefconnectmx.com`). Para repartir autoridad entre ambos, enlazar desde WordPress a
    la aplicación con anclas descriptivas ("Chefs privados en Sayulita" → `/es/zones/sayulita`) y no solo con "Register".

## Qué decidir

- **Dónde vivirá la aplicación**: si reemplaza al sitio actual en el dominio raíz, hay que agregar redirecciones 301 de las URL viejas
  (`/our-chefs/`, `/our-mixologists/`, `/register/`, `/login/`, `/contact/`, `/blog/`) a sus equivalentes; si queda en el subdominio, no.
- **Idioma por defecto**: el sitio actual es inglés; la aplicación abre en español (`/es`) y ofrece `/en`.
