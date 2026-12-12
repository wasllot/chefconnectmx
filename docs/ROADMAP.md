# Estado por requerimiento y siguiente trabajo

Leyenda: ✅ construido y probado en local · 🟡 construido, con una salvedad indicada · ⬜ pendiente. "Probado en local" significa
pruebas automáticas de la API de Laravel (dominio, casos de uso e integración contra MySQL real) y del front (adaptadores HTTP y
web), más un recorrido manual del front contra la API en desarrollo; **nada se ha ejecutado todavía contra Mercado Pago, el SMTP
de producción, la API de Claude ni las plataformas de analítica reales** (no hay credenciales). Eso es lo primero que hay que
validar (ver [ASSUMPTIONS.md](ASSUMPTIONS.md) y la lista de [DEPLOY-PLESK.md](DEPLOY-PLESK.md)).

El avance de la plataforma de contenido (editor visual, SEO, paneles, diseño premium) se lleva por fases en
[PLAN-PLATAFORMA-PREMIUM.md](PLAN-PLATAFORMA-PREMIUM.md).

## Requerimientos funcionales

| RF    | Módulo               | Estado | Qué hay y qué falta                                                                                                                                                                                                                                                                                                                                |
| ----- | -------------------- | :----: | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Catálogo             |   ✅   | Listado de aliados publicados con tipo, zonas, calificación y rango "desde $X hasta $Y"; foto de perfil (o iniciales).                                                                                                                                                                                                                             |
| RF-02 | Filtros              |   ✅   | Tipo, zona, estilo, invitados, fecha (a nivel de día) y precio máximo; combinados devuelven solo quien cumple todo.                                                                                                                                                                                                                                |
| RF-03 | Perfil público       |   ✅   | URL legible por idioma, SSR, `hreflang`, canónica, datos estructurados (schema.org, con fotos), galería de fotos y reseñas.                                                                                                                                                                                                                        |
| RF-04 | Platillos y paquetes |   ✅   | Panel del aliado: platillos por categoría y paquetes de 3 a 4 con tiempos (entrada, fuerte, postre…), platillos a elegir y equipo incluido. Un paquete con reservas nunca se reescribe: al guardar se archiva la versión anterior y se crea una nueva.                                                                                             |
| RF-05 | Precios              |   ✅   | Escalones por número de invitados validados (sin huecos ni traslapes, también en BD), total recalculado en el servidor, rango sugerido junto al editor. **La tabla de rangos sugeridos está vacía a propósito** (no se inventaron cifras): el negocio debe cargarla.                                                                               |
| RF-06 | Disponibilidad       |   ✅   | Ventanas semanales, fechas bloqueadas, máximo semanal y empalmes (con restricción en BD), editables por el aliado.                                                                                                                                                                                                                                 |
| RF-07 | Solicitud            |   ✅   | Formulario completo con validación en servidor, consentimiento de salud, datos fiscales opcionales y aceptación de T&C.                                                                                                                                                                                                                            |
| RF-08 | Aceptación           |   ✅   | Aceptar/rechazar desde el panel de solicitudes, plazos de 24 h/6 h, vencimiento automático por cron.                                                                                                                                                                                                                                               |
| RF-09 | Alternativos         |   ✅   | Si un aliado rechaza o no responde, la reserva ofrece aliados del mismo tipo, zona, fecha e invitados; al elegir uno, el formulario llega con los datos ya capturados (el comensal solo escoge paquete y confirma).                                                                                                                                |
| RF-10 | Pago                 |   🟡   | Enlace de Mercado Pago que vence, webhook firmado/idempotente, aviso de no reembolsable. **No se ha probado con credenciales reales.**                                                                                                                                                                                                             |
| RF-11 | Cancelación          |   ✅   | Política automática completa (tramos, fuerza mayor, quién absorbe la comisión), reembolso idempotente ejecutado por el administrador y reprogramación sin costo por fuerza mayor desde la reserva del comensal.                                                                                                                                    |
| RF-12 | Reclamaciones        |   ✅   | Ventanas (1 h / 24 h) respetadas; el comensal abre la reclamación con fotos o PDF; el aliado responde con su versión y evidencia en 48 h; el administrador la resuelve con un resultado tipificado (reembolso parcial o total, crédito o sin cambio) y, si aplica, descuento al aliado. Una reclamación abierta o un contracargo retienen el pago. |
| RF-13 | Liquidación          |   ✅   | Lista de pagos debidos (48 h tras el servicio, sin reclamaciones), registro del pago con referencia, descuento automático del cargo pendiente al aliado cuando cabe completo, y exportación CSV (pendientes y registrados) protegida contra inyección de fórmulas.                                                                                 |
| RF-14 | Reseñas              |   ✅   | El comensal reseña reservas concluidas (1–5, una por reserva, nombre y apellido inicial); el administrador oculta reseñas; el promedio solo cuenta las visibles.                                                                                                                                                                                   |
| RF-15 | Cuentas              |   ✅   | Registro rápido (nombre, correo, celular), inicio/cierre de sesión, verificación de correo (enlace de un solo uso) y **recuperación de contraseña** (enlace que vence en 1 h; respuesta neutra para no revelar si el correo existe).                                                                                                               |
| RF-16 | Alta de aliado       |   ✅   | Formulario con validación de CURP/RFC/CLABE (dígito verificador), ≥ 2 años de experiencia y 5 documentos (INE, domicilio, CV, foto, constancia fiscal) a un bucket privado validado por firma del archivo. El administrador revisa, aprueba o rechaza con nota; el aliado recibe correo.                                                           |
| RF-17 | Administración       |   ✅   | Panel: solicitudes de aliados (con documentos), aliados (ocultar/mostrar, avisos por contratación fuera de la plataforma), reservas, reembolsos, pagos con anomalías, reclamaciones, liquidaciones y reseñas. Todo queda en la bitácora de auditoría.                                                                                              |
| RF-18 | Notificaciones       |   ✅   | Los 8 eventos de la lista más reprogramación y recuperación de contraseña, en español e inglés, al destinatario correcto.                                                                                                                                                                                                                          |
| RF-19 | WhatsApp             |   ✅   | Botones `wa.me` con folio prellenado (y evento de analítica); el número del aliado nunca se expone. El grupo lo crea el equipo a mano.                                                                                                                                                                                                             |
| RF-20 | Idiomas              |   🟡   | Interfaz y URLs en es/en con selector. Traducción asistida del contenido del aliado con la API de Claude (escribe en un idioma y el otro se traduce y se puede corregir). **El adaptador nunca se ejecutó contra la API real**; sin `ANTHROPIC_API_KEY` el otro idioma queda vacío.                                                                |
| RF-21 | Legal                |   🟡   | Se guarda versión y fecha de aceptación (registro y solicitud) y las páginas existen. **Falta el texto legal definitivo, que debe revisar un abogado.**                                                                                                                                                                                            |

Otros requisitos de la especificación:

- ✅ Sitemap (incluye zonas y ocasiones), robots, `hreflang` y datos estructurados · cabeceras de seguridad.
- ✅ Landings por zona (`/zones/<zona>`) y por ocasión (`/occasions/<ocasión>`: Navidad, Año Nuevo, cumpleaños, cena romántica,
  despedida, bodas pequeñas) en ambos idiomas.
- 🟡 Analítica: carga de GA4, Meta Pixel y Google Ads **solo tras el consentimiento** del visitante, con los eventos
  `view_profile`, `begin_booking`, `begin_payment`, `purchase` (sin duplicarse por folio), `ally_application_submitted` y
  `whatsapp_click`. **Falta crear las cuentas/propiedades, configurar los identificadores y verificar los eventos en cada
  plataforma, y dar de alta Search Console** (requiere acceso al dominio).
- ⬜ Respaldos de la base de datos y de `backend/storage/` (configurar en Plesk y probar una restauración).
- ⬜ Correcciones del sitio WordPress (fuera de este repositorio).

## Siguiente trabajo (orden sugerido)

1. **Validar contra servicios reales** en el servidor Plesk: desplegar API y front, hacer un cobro y un reembolso pequeños en
   Mercado Pago con credenciales de prueba (incluida la firma del webhook), enviar correos por el SMTP del dominio, probar la
   traducción con una llave de Claude y verificar los eventos de analítica. Es la mayor fuente de riesgo restante.
2. **Texto legal definitivo** (T&C y Aviso de Privacidad) y decisión sobre el cargo por traslado (ver ASSUMPTIONS).
3. **Cargar los rangos de precio sugeridos** (`price_guidelines`) cuando el negocio los defina.
4. **Pruebas de interfaz (E2E)** del recorrido completo con Playwright y axe (fase F6 del plan premium); hoy se verificó a mano y
   los casos de uso tienen pruebas de integración en la API.

## Deuda técnica conocida

- Los correos son de mejor esfuerzo: quedan en la bandeja de salida (`email_deliveries`) con hasta 5 reintentos; uno que los agota
  queda «Fallido» en Administración → Correos para reenviarlo, pero no revierte nada ni avisa por otro canal.
- Sin CSP estricta (requiere nonces en Next); sí hay cabeceras de seguridad básicas.
- El catálogo pagina con `limit/offset` (suficiente para decenas de aliados; usar keyset si crece).
- Las páginas se renderizan en cada solicitud (`force-dynamic`); solo el contenido del CMS se cachea. Si el tráfico lo pide,
  cachear también el catálogo y las landings.
- Cada página hace varias llamadas a la API desde el servidor del front (en la misma máquina son de pocos milisegundos); si se
  separan, medir y agrupar las más frecuentes.
