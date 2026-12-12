# Supuestos y pendientes

Donde la especificación dejaba algo abierto o ambiguo, construí con el supuesto que sigue y lo dejé **configurable o
aislado en un solo lugar**. Revísalos con los socios; cambiarlos es barato.

## Pendientes de negocio que la especificación deja abiertos

| Tema                                                        | Supuesto aplicado                                                                                                                                                                                                                     | Dónde cambiarlo                                                           |
| ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| Comisión de Mercado Pago en una reserva **sin cancelación** | La absorbe ChefConnectMX (el aliado recibe exactamente total − 18 %).                                                                                                                                                                 | `BusinessRules.gatewayFeeOnFulfilledBooking` / `GATEWAY_FEE_ON_FULFILLED` |
| Retenciones de IVA e ISR de plataformas                     | **No se calculan.** El pago al aliado es `total − 18 %`. Falta el criterio del contador.                                                                                                                                              | `backend/app/Domain/Pricing/PriceTiers.php` (`splitCommission`)           |
| Cargo por traslado fuera de zona                            | **No hay cobro en la plataforma.** La reserva solo se acepta dentro de las zonas del aliado; el perfil avisa que fuera de ellas el traslado se acuerda directamente (contradice el art. 7.1 de los T&C; pendiente de decisión legal). | `ally_zones`, `profile.outOfZone`                                         |
| Rango de precios sugerido                                   | **La tabla `price_guidelines` está vacía** a propósito (no inventé cifras). La función de comparación existe y nunca bloquea.                                                                                                         | `backend/database/seeders/ReferenceDataSeeder.php`                        |
| Textos legales                                              | Las páginas existen y registran la **versión** aceptada, pero el texto definitivo está pendiente de revisión legal.                                                                                                                   | `TERMS_VERSION`, `PRIVACY_VERSION`                                        |
| Proveedor de hosting / subdominio / correo / WhatsApp       | Configurables por variables de entorno.                                                                                                                                                                                               | `.env.example`                                                            |

## Interpretaciones de reglas ambiguas

- **Tramos de cancelación**: "más de 20 días" se evalúa estricto (`> 20 días`) y "7 días o menos" inclusivo (`≤ 7 días`). Todo lo
  que cae entre 7 y 20 días (incluido exactamente 20) es el tramo del 50 %. Así no queda un hueco entre "8 a 20" y "7 o menos".
  Los días se miden en tiempo transcurrido (24 h), no en días de calendario.
- **Quién absorbe la comisión de la pasarela al cancelar**: se descuenta del reembolso del comensal. Si lo reembolsable es menor
  que la comisión (p. ej. el tramo sin reembolso), el faltante lo absorbe ChefConnectMX, **nunca el aliado**. Si cancela el
  aliado, se le registra un cargo (`ally_charge_cents`) para descontar de pagos futuros.
- **Pago al aliado tras una cancelación**: "lo retenido menos el 18 %", como dice la especificación.
- **Plazos**: el plazo de aceptación se mide desde la solicitud y el de pago **desde la aceptación**; cada uno elige 24 h o 6 h
  según falten más o menos de 72 h _en ese momento_. El enlace de pago vence con el plazo de pago.
- **Reserva no reembolsable**: se marca al aceptar si faltan 7 días o menos (mismo umbral del tramo "sin reembolso").
- **Fuerza mayor**: solo el administrador la declara. No cancela: concede reprogramar sin costo dentro de 6 meses
  (`Booking.reschedule`). El comensal elige la nueva fecha desde su reserva; el aliado y el comensal reciben aviso.
- **Reclamaciones**: la ventana corre desde el inicio del servicio hasta 1 h (incumplimiento) o 24 h (salud/daños) después de que
  termina. Una reclamación abierta retiene el pago al aliado hasta que el administrador la resuelve. La reclamación es solo texto (sin evidencia adjunta).
- **Liquidación**: corresponde 48 h después de que **termina** el servicio, con la reserva ya concluida y sin reclamaciones.
- **Disponibilidad**: el evento debe empezar y terminar el mismo día local; no cruza medianoche. El filtro de fecha del catálogo
  es a nivel de día (hay ventana ese día de la semana y no está bloqueado); la reserva valida el horario exacto, los empalmes y el
  máximo de eventos por semana.
- **Zona horaria**: hora del centro de México con desfase fijo UTC−6 (México eliminó el horario de verano en 2022). Está aislado
  en `src/domain/shared/time.ts`.
- **Alergias**: las restricciones por salud solo se comparten con el aliado si el comensal dio su consentimiento expreso; sin él
  no se acepta la solicitud, y el correo al aliado omite el dato si no hubo consentimiento.
- **Roles**: todo registro público nace como comensal. Aliado y administrador se asignan por el equipo (la tabla `users`).
  El rol **nunca** se toma de los metadatos del registro (hay una prueba).
- **Pagos que no se pueden aplicar**: los pagos aprobados que no se pueden aplicar (monto distinto, reserva vencida, pago duplicado) quedan en `payments`
  con una anomalía y en la bitácora; **no se reembolsan solos**. El administrador los revisa en **Reembolsos y pagos**.

### Aliados: aprobación, publicación y edición

- **"Aprobado" no es "publicado"**. El equipo aprueba la identidad y los documentos (`status = approved`); el aliado decide cuándo
  aparecer en el catálogo (`published_at`). Para publicar debe cumplir una lista: biografía de 80 a 120 palabras, al menos 3 fotos
  de galería, de 3 a 4 paquetes válidos, zonas, CLABE y disponibilidad. Si un cambio posterior deja el perfil incompleto, **se
  despublica solo**. El administrador puede además ocultarlo (`hidden`).
- **Paquetes con reservas no se reescriben**. Al guardar un paquete que ya tiene reservas se archiva la versión anterior y se crea
  una nueva, así cada reserva conserva exactamente lo que el comensal contrató.
- **Cargo al aliado por cancelación propia**. La comisión de la pasarela que se genera cuando el aliado cancela queda como cargo
  (`ally_charge_cents`). Al registrar su siguiente pago se descuenta **solo si cabe completo**; si no, se conserva para el siguiente.
- **Traducción asistida**: el aliado escribe en su idioma y, si deja vacío el otro, se traduce con la API de Claude y puede
  corregirse. Es de mejor esfuerzo: si la API falla o no hay llave, el guardado funciona y el otro idioma queda vacío (el sitio
  muestra el idioma disponible).
- **Cierre del día**: una ventana que termina a las `00:00` se interpreta como "hasta el final del día" (24:00).
- **Archivos**: solo JPG, PNG, WebP y PDF (los documentos), validados por la **firma del archivo** y no por la extensión; fotos de
  hasta 8 MB, máximo 12 en la galería. Los documentos del alta viven en un bucket privado que solo el administrador consulta.
- **Exportaciones CSV**: las celdas que empiezan con `=`, `+`, `-` o `@` se neutralizan para evitar inyección de fórmulas en Excel.

### Analítica y privacidad

- Ningún script de GA4, Meta Pixel o Google Ads se carga **hasta que el visitante acepta** (se guarda en `localStorage`). Sin
  identificadores configurados no se muestra el aviso de consentimiento ni se carga nada.
- El evento `purchase` se envía una sola vez por folio, aunque se recargue la página de confirmación.
- Los eventos solo llevan datos de la transacción (monto, moneda, folio) y del aliado visto; no se envían el nombre, correo, teléfono ni dirección del comensal.

### Funciones de la Ola 1 (F5)

Todas las cifras son configurables en `backend/config/chefconnect.php` / `BusinessRules`; el detalle de cada contrato está en
`docs/API-F5-OFERTA.md`, `docs/API-F5-OPERACION.md` y `docs/API-F5-DINERO.md`.

- **Qué incluye / qué no** (P-01): 9 conceptos cerrados (compras, servicio, limpieza, equipo, vajilla, bebidas, meseros, propina,
  IVA) más una nota por idioma. «No incluido» significa que el aliado no lo pone; la plataforma nunca suma extras al total. El
  traslado no es editable: dentro de las zonas del aliado va incluido y fuera se acuerda aparte. Reparto por omisión: el chef
  incluye compras, servicio, limpieza y equipo; mixólogo y sommelier incluyen además vajilla/cristalería y bebidas.
- **Total estimado**: vista previa con los escalones publicados; el total que vale lo calcula el servidor al enviar la solicitud.
- **Verificación visible** (P-02): solo se muestra lo que tiene evidencia guardada (documentos no rechazados, CURP/RFC/CLABE
  capturados, años de experiencia); la fecha es la de aprobación de la solicitud.
- **Plazo de reembolso** (P-03): «de 5 a 10 días hábiles». **Sin validar** contra Mercado Pago.
- **Alergias** (P-05): los 14 alérgenos de declaración obligatoria más «otro» (que exige describirlo), con gravedad leve o grave.
  Declarar alérgenos cuenta como dato de salud y exige el consentimiento. El aliado debe confirmarlas expresamente para aceptar.
- **Recordatorios** (A-04): 7 días, 48 h, 24 h (pide confirmar asistencia al aliado) y 3 h; un tramo que ya pasó no se envía
  tarde y reprogramar los reinicia.
- **Check-in** (A-04): solo el aliado de la reserva; ventana de 4 h antes del inicio a 6 h después del fin; en orden «Voy en
  camino → Inicié → Terminé»; repetir un paso conserva la hora original. Si el aliado no confirma asistencia todavía no se avisa a
  nadie (pendiente).
- **Plantillas de rechazo** (A-02): hasta 20 por aliado, en es y en; solo para rechazar.
- **Reclamaciones** (M-03): hasta 5 archivos de 8 MB (foto o PDF, por firma) por envío; el aliado tiene 48 h corridas para
  responder; resultados: reembolso parcial, total, crédito o sin cambio. El descuento al aliado solo acompaña a un reembolso y no
  excede su pago de esa reserva. El **crédito se registra pero se aplica a mano** (no hay monedero).
- **Contracargos** (M-04): plazo de 10 días corridos (o el de Mercado Pago si es menor); retienen el pago de esa reserva; perder
  uno no descuenta al aliado automáticamente. El formato del aviso de contracargo de Mercado Pago está **sin validar**.
- **CLABE** (M-06): la primera captura no retiene; cada cambio retiene el siguiente pago 72 h y avisa al aliado; más de 2 cambios
  en 30 días bloquea los pagos hasta revisión. Solo se guarda la huella HMAC y los 4 últimos dígitos para la lista de bloqueo.
- **Correos** (M-07): cada correo queda en `email_deliveries`; hasta 5 intentos con espera creciente de 1 min a 1 h
  (`mail:retry-due` cada minuto). No se borran los enviados. Las plantillas editables quedan para la Ola 2.
- **Asistencia sin confirmar**: si a 12 h del evento (`ATTENDANCE_ALERT_HOURS`) el aliado no la confirmó, la reserva aparece en
  la cola de trabajo del administrador y se avisa una vez por correo al buzón de soporte; sale al confirmarse o al terminar el
  evento.
- **Límites de uso de la API**: 300 peticiones por minuto por persona o IP y 20 intentos de cuenta por minuto por IP (8 por correo).
  La IP es la del visitante, que el front reenvía firmada; sin ella contaría la del servidor del front.

## Cosas que debes validar antes de cobrar de verdad

1. **Firma del webhook de Mercado Pago** (`backend/app/Infrastructure/Payments/MercadoPagoWebhookVerifier.php`): implementa el
   esquema documentado (`x-signature` con `ts` y `v1`, HMAC-SHA256 de `id:…;request-id:…;ts:…;`), pero la especificación pide
   validar cada integración contra la documentación vigente. Pruébalo con una notificación real del _simulador de webhooks_ de
   Mercado Pago.
2. **Adaptador de Mercado Pago** (`MercadoPagoGateway.php`): **no se ha ejecutado contra su API** (no hay credenciales). Haz un
   cobro y un reembolso de prueba con montos pequeños.
3. **Base de datos en el servidor**: las migraciones de Laravel se prueban contra MariaDB 10.4 en local; aplícalas en el MySQL/MariaDB
   de Plesk y corre `php artisan chefconnect:check` (ver [DEPLOY-PLESK.md](DEPLOY-PLESK.md)).
4. **Respaldos** de la base de datos y de `backend/storage/` (con `APP_KEY`, sin la cual no se leen CURP, RFC ni CLABE).
5. **Correo**: SPF/DKIM/DMARC del dominio para que los avisos no lleguen a spam.
6. **Traducción con Claude** (`backend/app/Infrastructure/Translation/ClaudeTranslationService.php`): la lectura de la respuesta
   está probada con textos de ejemplo, pero el adaptador no se ha ejecutado contra la API real. Prueba con una llave y revisa el
   modelo configurado.
7. **Archivos**: subir, borrar y servir fotos públicas y documentos privados en el servidor real, y confirmar los límites de
   tamaño de subida del hosting (PHP `upload_max_filesize`/`post_max_size` y `bodySizeLimit` de las Server Actions, en 45 MB).
8. **Analítica**: crear las propiedades de GA4/Meta/Ads, poner los identificadores y comprobar en sus herramientas de depuración
   que llegan los 6 eventos; dar de alta Search Console.
9. **Contracargos y reembolsos**: el aviso de contracargo (`chargebacks` en el webhook) y el plazo real de reembolso que se
   promete al comensal salen de la documentación, no de una prueba. Valídalos con la cuenta de prueba de Mercado Pago y ajusta
   `refundProcessingBusinessDays` y el plazo de disputa si difieren.

## Diferencias deliberadas respecto a la propuesta

- **API en Laravel + MySQL en lugar de Supabase**, porque el servidor de producción es Plesk; el front en Next.js se conserva y
  solo habla con la API (razón en [ARCHITECTURE.md](ARCHITECTURE.md)).
- **El contenido de los aliados tiene un campo por idioma** (`*_es`, `*_en`) en lugar de una tabla de traducciones: es más simple
  de consultar y de indexar para SEO, y alcanza para dos idiomas. Si se agrega un tercero conviene migrar a una tabla aparte.
- **La traducción asistida es un puerto** (`TranslationService`) con el adaptador de Claude y uno nulo, para poder sustituir el
  proveedor y para que el panel funcione sin llave.
