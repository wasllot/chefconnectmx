# Contrato de la API (`/api/v1`)

La API de Laravel ([BACKEND-LARAVEL.md](BACKEND-LARAVEL.md)) y el front de Next.js se construyen contra este contrato. Para no
duplicar cada campo aquí, la **forma exacta de cada cuerpo y de cada respuesta son los tipos de TypeScript que ya existen**
(`src/application/**`, `src/domain/**`), citados abajo, serializados con las reglas de la sección siguiente. Si un tipo del TS
cambia, cambia el contrato.

> Contratos complementarios: [API-CMS.md](API-CMS.md) (contenido, medios y SEO) y [API-PANELS.md](API-PANELS.md) (paneles).

## Reglas generales

- **Base**: `{APP_URL}/api/v1`. JSON con `Content-Type: application/json` (salvo archivos: `multipart/form-data`).
- **Autenticación**: `Authorization: Bearer <token>` (Sanctum). El token sale de `POST /auth/login`, `/auth/register` o
  `/auth/email-link/redeem` y vive 7 días. El front lo guarda en una cookie httpOnly y lo reenvía **desde su servidor**: el navegador
  nunca habla con la API.
- **Identidad solo por token**: el cuerpo nunca trae `actor`, `userId` del que actúa ni `dinerId`; la API los toma del token.
- **Éxito**: `200` (o `201` al crear) con `{ "data": <resultado> }`. Los casos de uso que devuelven `void` responden `{ "data": null }`.
- **Error**: `{ "error": { "code": "<ErrorCode>", "message": "…", "details": { … } } }`. `code` es un `ErrorCode` del dominio
  (`src/domain/shared/errors.ts`) o uno de transporte: `unauthenticated` (401), `validation_failed` (422, con
  `details.fields`), `too_many_requests` (429), `http_error`. Estado HTTP por código: ver `App\Http\Support\ErrorStatus`
  (401 `invalid_credentials`/`invalid_webhook_signature`; 403 `forbidden`/`email_not_verified`; 404 `not_found`;
  409 `concurrency_conflict`/`slot_taken`/`email_already_registered`; 502 `payment_gateway_failure`/`upload_failed`; el resto 422).
  El front reconstruye un `Result` a partir de esto: `{ ok: true, value }` o `{ ok: false, error: DomainError(code, message, details) }`.
- **Lecturas que pueden no existir** (`getProfile`, `getViewByFolio`, `findDocument`, `getByUserId`): `404 not_found`; el cliente lo
  convierte en `null`.
- **Autorización de lectura**: una reserva solo la ven su comensal, su aliado y el administrador (a cualquier otra persona: `404`, no `403`).

### Serialización (TS → JSON)

| Tipo TS                                 | JSON                                                                                                                                                                                                                                                   |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `Date`                                  | cadena ISO‑8601 UTC con milisegundos y `Z`: `"2027-01-10T18:00:00.000Z"` (como `Date.toISOString()`)                                                                                                                                                   |
| `Money`                                 | **entero en centavos** (`125000`). Nunca decimales                                                                                                                                                                                                     |
| fecha local `YYYY-MM-DD`, hora `HH:MM`  | cadena, igual                                                                                                                                                                                                                                          |
| `LocalizedText`                         | `{ "es": "…", "en": "…" }`                                                                                                                                                                                                                             |
| uniones/enum (`'chef'`, `'requested'`…) | la misma cadena en minúsculas                                                                                                                                                                                                                          |
| `readonly T[]`                          | arreglo; `null` explícito para "sin valor"; **nunca se omiten claves**                                                                                                                                                                                 |
| `Booking` (entidad)                     | `BookingDto`: las propiedades de `BookingProps` (`src/domain/booking/booking.ts`) con `Money`→centavos y `Date`→ISO. `cancellation` (`RefundOutcome`/`RescheduleOutcome`/`NoChargeOutcome`) con sus `Money` como centavos y `rescheduleUntil` como ISO |
| `BookingView`                           | `{ booking: BookingDto, diner, ally, package, zone }` (`src/application/read-models/booking-view.ts`)                                                                                                                                                  |
| `SessionUser`                           | `{ id, role, fullName, email, phone, locale }`                                                                                                                                                                                                         |
| `BusinessRules`                         | el objeto de `src/domain/rules/business-rules.ts`, mismas claves en camelCase                                                                                                                                                                          |

Entradas: mismas propiedades que el `*Input` del caso de uso (camelCase), **sin** `actor`/`dinerId`. Las fechas llegan en ISO.
Las listas vacías son `[]`, nunca se omiten.

### Archivos

Subidas por `multipart/form-data` (campos de texto con el nombre del campo del `*Input` y los archivos como parte del formulario).
Se validan en el servidor por su **firma real** (no por la extensión ni el `Content-Type`), máximo 8 MB, PDF/JPEG/PNG/WebP
(`src/application/uploads.ts`). Las fotos públicas se sirven en `{APP_URL}/storage/ally-media/{ruta}`; el campo `*_path`/`avatarPath`
que devuelve la API es la ruta **relativa** (`demo/slug/foto.jpg`) y el front arma la URL con `mediaBaseUrl` de `GET /meta`. Los
documentos privados se descargan solo por `GET /admin/documents/{id}`.

## Endpoints

Auth: **P** pública · **U** cualquier sesión · **D** comensal · **A** aliado · **M** administrador. «Entrada»/«Resultado» citan
el tipo de TS correspondiente.

### Cuentas — `routes/api/auth.php` (límite `throttle:auth` en las que escriben)

| Método y ruta                  | Auth | Entrada                                        | Resultado (`data`)                                                                                                                                                                                                                                           |
| ------------------------------ | ---- | ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `POST /auth/register`          | P    | `{ fullName, email, phone, password, locale }` | `{ needsEmailVerification: boolean, token: string \| null, user: SessionUser \| null }`. Las versiones de T&C y privacidad las pone la API (`config('chefconnect')`); crea la cuenta como `diner`. Sin verificación requerida abre sesión (token y usuario). |
| `POST /auth/login`             | P    | `{ email, password }`                          | `{ token, user: SessionUser }`. `invalid_credentials` (mismo trabajo exista o no el correo); `email_not_verified` si aplica                                                                                                                                  |
| `POST /auth/logout`            | U    | —                                              | `null` (revoca el token actual)                                                                                                                                                                                                                              |
| `GET /auth/me`                 | U    | —                                              | `SessionUser` (`401` si el token no sirve)                                                                                                                                                                                                                   |
| `POST /auth/password/forgot`   | P    | `{ email, locale }`                            | `null` siempre (no revela si el correo existe); manda el enlace por correo                                                                                                                                                                                   |
| `POST /auth/email-link/redeem` | P    | `{ code }`                                     | `{ token, user }`. Canjea un código de un solo uso (verificación o recuperación); `invalid_credentials` si venció/ya se usó                                                                                                                                  |
| `PUT /auth/password`           | U    | `{ newPassword }`                              | `null`. `weak_password` si tiene menos de 8 caracteres                                                                                                                                                                                                       |

El enlace del correo apunta al front: `{FRONTEND_URL}/auth/callback?code=<código>&next=/<locale>/reset-password` (el front ya tiene esa ruta).

### Catálogo público — `routes/api/catalog.php`

| Método y ruta                       | Auth | Entrada (query)                                                                                                                                | Resultado                                                                                                            |
| ----------------------------------- | ---- | ---------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `GET /catalog/allies`               | P    | `CatalogFilters`: `type, zoneSlug, cuisineSlug, guests, date, minPricePerPerson, maxPricePerPerson` (centavos), `excludeAllyId, limit, offset` | `AllyListItem[]` (`CatalogReader.search`)                                                                            |
| `GET /catalog/allies/{type}/{slug}` | P    | —                                                                                                                                              | `AllyProfileView` (`getProfile`; `404` si no)                                                                        |
| `GET /catalog/slugs`                | P    | —                                                                                                                                              | `{ type, slug, updatedAt }[]` (`listPublicSlugs`)                                                                    |
| `GET /catalog/zones`                | P    | —                                                                                                                                              | `ZoneSummary[]`                                                                                                      |
| `GET /catalog/cuisines`             | P    | —                                                                                                                                              | `CuisineSummary[]`                                                                                                   |
| `GET /meta`                         | P    | —                                                                                                                                              | `{ rules: BusinessRules, termsVersion, privacyVersion, supportEmail, whatsappNumber: string \| null, mediaBaseUrl }` |

### Reservas y pagos — `routes/api/bookings.php`

| Método y ruta                       | Auth                   | Entrada                                                                  | Resultado                                                                                            |
| ----------------------------------- | ---------------------- | ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| `POST /bookings`                    | D                      | `SubmitBookingRequestInput` (sin `dinerId`)                              | `201` `{ bookingId, folio }`                                                                         |
| `GET /bookings`                     | D, A                   | —                                                                        | `BookingView[]`: del comensal (`listForDiner`) o, si es aliado, las de su perfil (`listForAllyUser`) |
| `GET /bookings/{folio}`             | D, A, M                | —                                                                        | `{ view: BookingView, hasReview: boolean }` (`404` si no es parte ni admin)                          |
| `POST /bookings/{folio}/accept`     | A                      | `AcceptBookingRequestInput` (menos `actor`/`folio`)                      | `null`                                                                                               |
| `POST /bookings/{folio}/reject`     | A                      | `RejectBookingRequestInput`                                              | `null`                                                                                               |
| `POST /bookings/{folio}/cancel`     | D, A, M                | `CancelBookingInput`                                                     | `CancelBookingOutput`                                                                                |
| `POST /bookings/{folio}/reschedule` | (según el caso de uso) | `RescheduleBookingInput`                                                 | `null`                                                                                               |
| `POST /bookings/{folio}/review`     | D                      | `SubmitReviewInput` (`rating`, `comment`)                                | `null`                                                                                               |
| `POST /bookings/{folio}/claims`     | D                      | `OpenClaimInput` (`type`, `description`, `evidencePaths?`)               | `201` `{ claimId }`                                                                                  |
| `POST /webhooks/mercadopago`        | P                      | el webhook tal cual (encabezados, query y cuerpo crudos; sin `throttle`) | `200` `{ outcome }`; firma inválida `401 invalid_webhook_signature`                                  |

La autorización fina (de quién es la reserva, en qué estado) la decide cada caso de uso; la API responde con su `ErrorCode`.

### Panel del aliado — `routes/api/studio.php`

| Método y ruta                | Auth | Entrada                                                                                                                                                 | Resultado                                                                                                                                                            |
| ---------------------------- | ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /ally/studio`           | U    | —                                                                                                                                                       | `{ studio: StudioView \| null, readiness: StudioReadiness \| null }` (`getByUserId` del que pregunta; `readiness` = `evaluateStudioReadiness`, calculada por la API) |
| `PATCH /ally/profile`        | A    | `UpdateAllyProfileInput` (perfil, zonas, cocinas…)                                                                                                      | `{ unpublished: boolean }`                                                                                                                                           |
| `PUT /ally/payout-account`   | A    | `{ clabe }`                                                                                                                                             | `null`                                                                                                                                                               |
| `POST /ally/dishes`          | A    | `SaveDishInput`                                                                                                                                         | `{ dishId }`                                                                                                                                                         |
| `DELETE /ally/dishes/{id}`   | A    | —                                                                                                                                                       | `null`                                                                                                                                                               |
| `PUT /ally/packages`         | A    | `SavePackageInput`                                                                                                                                      | `{ packageId }`                                                                                                                                                      |
| `DELETE /ally/packages/{id}` | A    | —                                                                                                                                                       | `null`                                                                                                                                                               |
| `PUT /ally/availability`     | A    | `{ windows: WeeklyWindow[], blockedDates: string[] }`                                                                                                   | `null`                                                                                                                                                               |
| `POST /ally/gallery`         | A    | multipart: `file` (`AddGalleryPhoto`)                                                                                                                   | `null` (o la ruta nueva si el caso de uso la devuelve)                                                                                                               |
| `DELETE /ally/gallery`       | A    | `{ path }` (`RemoveGalleryPhoto`)                                                                                                                       | `null`                                                                                                                                                               |
| `PUT /ally/avatar`           | A    | multipart: `file` (`SetAvatar`)                                                                                                                         | `null`                                                                                                                                                               |
| `POST /ally/publish`         | A    | —                                                                                                                                                       | `null` (`publish_blocked` con `details` si falta algo)                                                                                                               |
| `POST /ally/unpublish`       | A    | —                                                                                                                                                       | `null`                                                                                                                                                               |
| `POST /ally-applications`    | U    | multipart: campos de `SubmitAllyApplicationInput` + un archivo por documento (`ine`, `proof_of_address`, `cv`, `professional_photo`, `tax_certificate`) | `201` `{ allyId }`                                                                                                                                                   |

### Administración — `routes/api/back-office.php` (todas `M`)

| Método y ruta                              | Entrada                                           | Resultado                                                               |
| ------------------------------------------ | ------------------------------------------------- | ----------------------------------------------------------------------- |
| `GET /admin/counts`                        | —                                                 | `AdminCounts`                                                           |
| `GET /admin/applications`                  | `?status=pending,rejected` (lista)                | `AllyApplicationView[]`                                                 |
| `GET /admin/allies`                        | —                                                 | `AllyAdminRow[]`                                                        |
| `GET /admin/bookings`                      | `?limit=&status=`                                 | `BookingView[]` (`listRecent`)                                          |
| `GET /admin/refunds/pending`               | —                                                 | `RefundView[]`                                                          |
| `GET /admin/payments/anomalies`            | —                                                 | `PaymentAnomalyView[]`                                                  |
| `GET /admin/claims`                        | `?status=open\|resolved`                          | `ClaimView[]`                                                           |
| `GET /admin/payouts/due`                   | —                                                 | `DuePayoutGroup[]`                                                      |
| `GET /admin/payouts`                       | `?limit=`                                         | `PayoutRow[]`                                                           |
| `GET /admin/payouts/export`                | `?kind=due\|paid`                                 | CSV (`text/csv; charset=utf-8`) con `Content-Disposition`               |
| `GET /admin/reviews`                       | `?limit=`                                         | `ReviewRow[]`                                                           |
| `GET /admin/documents/{id}`                | —                                                 | el archivo (binario) con su `Content-Type` y nombre; `404` si no existe |
| `POST /admin/applications/{allyId}/review` | `ReviewAllyApplicationInput`                      | `null`                                                                  |
| `POST /admin/allies/{allyId}/warnings`     | `{ reason }` (`RecordExternalContractingWarning`) | `{ warnings, removed }` (lo que devuelva el caso de uso)                |
| `POST /admin/allies/{allyId}/visibility`   | `{ visible }` (`SetAllyVisibility`)               | `null`                                                                  |
| `POST /admin/refunds`                      | `CreateManualRefundInput`                         | `201` `{ refundId }`                                                    |
| `POST /admin/refunds/{id}/execute`         | —                                                 | `null`                                                                  |
| `POST /admin/claims/{id}/resolve`          | `{ resolution }`                                  | `null`                                                                  |
| `POST /admin/reviews/{id}/moderate`        | `{ visible }`                                     | `null`                                                                  |
| `POST /admin/payouts`                      | `RegisterPayoutInput`                             | `RegisterPayoutOutput`                                                  |

### Desarrollo — `routes/api/dev.php` (solo `APP_ENV=local` + `PAYMENTS_DRIVER=simulated` + `DEV_TOOLS=true`; si no, `404`)

| Método y ruta                    | Resultado                                                                                                                                      |
| -------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /dev/outbox`                | correos "enviados" (`outbox_messages`): `{ id, to, subject, text, html, createdAt }[]`                                                         |
| `GET /dev/checkout/{folio}`      | `BookingView` (para la página de pago simulado)                                                                                                |
| `POST /dev/checkout/{folio}/pay` | `{ outcome: 'approved' \| 'rejected' }` en el cuerpo de entrada; registra el pago simulado y procesa el webhook como si lo mandara la pasarela |

### Tareas programadas y salud

- No hay endpoint de cron: el planificador de Laravel (`routes/console.php`) corre `ExpireOverdueBookings`, `CompleteFinishedBookings` y
  `SendEventReminders` cada 5 minutos y procesa la cola de correos; en Plesk se dispara con `php artisan schedule:run` cada minuto
  (ver [DEPLOY-PLESK.md](DEPLOY-PLESK.md)).
- `GET /health` → `{ "data": { "status": "ok" } }` si la base de datos responde.

## Acuerdos con el cliente (front) — obligatorios para la API

El front ya está implementado contra este contrato (`src/infrastructure/api/`). Estos puntos completan lo que la tabla dejaba abierto;
la API debe cumplirlos tal cual:

1. **`{folio}` acepta también el UUID de la reserva.** Las rutas `/bookings/{folio}…` resuelven el parámetro como folio o, si tiene
   forma de UUID, como id. El cuerpo nunca trae `bookingId`: el controlador lo obtiene de la reserva resuelta.
2. **Multipart con PUT/PATCH/DELETE**: el cliente manda `POST` con el campo `_method` (y `X-HTTP-Method-Override`). Laravel lo acepta
   por defecto; no lo desactives.
3. **Alta de aliado (`POST /ally-applications`)**: campos con el nombre del `SubmitAllyApplicationInput`; `languages[]` repetido; los
   nulos (`transport`, `certifications`) se omiten; `yearsOfExperience` llega como cadena numérica; archivos como partes `ine`,
   `proof_of_address`, `cv`, `professional_photo`, `tax_certificate`. Un cuerpo demasiado grande (413) es `upload_invalid`.
4. **Resultados con valor** (en lugar de `null`): `DELETE /ally/dishes/{id}`, `DELETE /ally/packages/{id}`, `PUT /ally/availability` y
   `DELETE /ally/gallery` devuelven `{ unpublished: boolean }`; `POST /ally/gallery` y `PUT /ally/avatar` devuelven `{ path }`;
   `POST /admin/allies/{id}/warnings` devuelve al menos `{ removed: boolean }`.
5. **`cancellation` y `outcome`**: `{ kind: 'refund' | 'reschedule' | 'no_charge', … }`. Para `refund`: `party`, `tier`, `refund`,
   `retained`, `commission`, `allyPayout`, `allyCharge` (centavos enteros), `gatewayFeeBearer`, `offerAlternativeAlly`; para
   `reschedule`: `rescheduleUntil` (ISO).
6. **Archivos** (`GET /admin/documents/{id}`, `GET /admin/payouts/export`) responden el binario aunque el cliente mande
   `Accept: application/json`; el CSV empieza con BOM UTF-8 (`\xEF\xBB\xBF`), como el de antes.
7. **Rutas sin sesión**: `/catalog/*`, `/meta`, `/health`, `/auth/{login,register,password/forgot,email-link/redeem}` y las de `/dev/*`
   (la página de pago simulado es anónima).
8. **Cuerpos de entrada** (sin `actor`, `dinerId` ni `bookingId`):

| Ruta                                       | Cuerpo                                                            |
| ------------------------------------------ | ----------------------------------------------------------------- |
| `POST /bookings/{folio}/accept`            | `{}`                                                              |
| `POST /bookings/{folio}/reject`            | `{ reason: string \| null }`                                      |
| `POST /bookings/{folio}/cancel`            | `{ reason, onBehalfOf? }` (los de `CancelBookingInput`)           |
| `POST /bookings/{folio}/reschedule`        | `{ newStartsAt }` (ISO)                                           |
| `POST /bookings/{folio}/review`            | `{ rating, comment }`                                             |
| `POST /bookings/{folio}/claims`            | `{ type, description, evidencePaths? }`                           |
| `POST /admin/refunds`                      | `{ bookingId, paymentId, amount, reason }` (`amount` en centavos) |
| `POST /admin/payouts`                      | `{ allyId, bookingIds, transferReference, paidAt? }`              |
| `POST /admin/applications/{allyId}/review` | `{ decision, note \| null }`                                      |
| `PUT /ally/availability`                   | `{ windows, blockedDates }`                                       |

Si un nombre de esta tabla no coincide con el `*Input` del TS, manda el TS: avisa y se corrige el cliente. 9. **Errores**: un `ErrorCode` conocido se respeta aunque venga con 5xx (p. ej. 502 `payment_gateway_failure`). Errores sin código de
negocio deben usar los de transporte (`unauthenticated`, `validation_failed`, `too_many_requests`, `http_error`, `not_found`).
