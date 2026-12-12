# Contrato de la API — F5 · Operación de reservas

Complementa [API.md](API.md) y [API-PANELS.md](API-PANELS.md) (mismas reglas: sobre `{ data }` / `{ error }`, fechas ISO‑8601 UTC
con milisegundos, dinero en centavos, nunca se omiten claves). Cubre P-05 (alergias estructuradas), A-02 (bandeja con detalle y
plantillas de mensaje), A-03 (ganancias: lo que se completó), A-04 (recordatorios por tramos y check-in del aliado) y la
disponibilidad pública que usa el formulario de reserva.

## Reglas configurables (`GET /meta` → `rules.operations`)

```json
"operations": {
  "reminderHours": [168, 48, 24, 3],
  "attendanceReminderHours": 24,
  "checkInOpensMinutesBefore": 240,
  "checkInClosesMinutesAfter": 360
}
```

| Clave                       | Qué es                                                                                       | Variable de entorno (API)       |
| --------------------------- | -------------------------------------------------------------------------------------------- | ------------------------------- |
| `reminderHours`             | Tramos de recordatorio antes del inicio, en horas (se normalizan de mayor a menor)           | `REMINDER_HOURS=168,48,24,3`    |
| `attendanceReminderHours`   | El recordatorio de ese tramo le pide al aliado **confirmar su asistencia**                   | `ATTENDANCE_REMINDER_HOURS`     |
| `checkInOpensMinutesBefore` | Desde cuántos minutos antes del inicio se puede marcar «Voy en camino» / «Inicié»            | `CHECK_IN_OPENS_MINUTES_BEFORE` |
| `checkInClosesMinutesAfter` | Hasta cuántos minutos después del fin (`endsAt`) se puede marcar cualquier paso del check-in | `CHECK_IN_CLOSES_MINUTES_AFTER` |

Viven en `App\Domain\Rules\OperationsRules` (sección `operations` de `BusinessRules`) y en `src/domain/rules/business-rules.ts`.

## Reserva: campos nuevos

Columnas nuevas en `bookings` (migración `2026_12_12_400001_add_allergies_and_check_in_to_bookings`), que **otros frentes leen**
(paquete de evidencia de reclamaciones):

| Columna                   | Tipo                | Qué guarda                                                                                                                                         |
| ------------------------- | ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| `allergens`               | `JSON` (lista) nulo | códigos de alérgenos (ver abajo), en orden canónico y sin repetir; `[]` si no hay (`NULL` en filas insertadas por fuera del repositorio = ninguno) |
| `allergy_severity`        | `VARCHAR(8)`        | `none` · `mild` · `severe` (CHECK)                                                                                                                 |
| `allergies_confirmed_at`  | `DATETIME(3)` nulo  | cuándo el aliado confirmó expresamente, al aceptar, que puede atender las alergias                                                                 |
| `attendance_confirmed_at` | `DATETIME(3)` nulo  | cuándo el aliado confirmó su asistencia (recordatorio de 24 h)                                                                                     |
| `on_the_way_at`           | `DATETIME(3)` nulo  | «Voy en camino»                                                                                                                                    |
| `started_at`              | `DATETIME(3)` nulo  | «Inicié»                                                                                                                                           |
| `finished_at`             | `DATETIME(3)` nulo  | «Terminé»                                                                                                                                          |

`BookingDto` (en `GET /bookings/{folio}`, `GET /bookings`, `GET /admin/bookings`…) agrega al **final** (después de `version`):

```json
"allergens": ["peanut", "other"],
"allergySeverity": "severe",
"allergiesConfirmedAt": "2027-01-10T19:00:00.000Z",
"attendanceConfirmedAt": null,
"onTheWayAt": null,
"startedAt": null,
"finishedAt": null
```

### Alérgenos (lista cerrada)

`gluten` · `crustaceans` · `egg` · `fish` · `peanut` · `soy` · `dairy` · `tree_nuts` · `celery` · `mustard` · `sesame` ·
`sulphites` · `molluscs` · `lupin` · `other` (los 14 de declaración obligatoria más «otro»). PHP: `App\Domain\Booking\Allergen`;
TS: `ALLERGENS` en `src/domain/booking/operations.ts`.

Reglas (dominio, `App\Domain\Booking\Allergies`):

- Con alérgenos, la gravedad es `mild` o `severe`; sin alérgenos, `none`. Si no cuadra → `422 allergy_details_invalid`.
- `other` exige describirlo en `dietaryRestrictions` (texto libre) → si falta, `422 allergy_details_invalid`.
- Una solicitud con alérgenos **es** una restricción de salud: exige el consentimiento de datos de salud (`healthConsent`) como
  hasta ahora → `422 health_consent_required`. Por eso el aliado siempre ve los alérgenos (RF-08).

## Endpoints

| Método y ruta                         | Auth | Entrada                                                | Resultado                                                   |
| ------------------------------------- | ---- | ------------------------------------------------------ | ----------------------------------------------------------- |
| `POST /bookings`                      | D    | lo de siempre + `allergens?`, `allergySeverity?`       | `201 { bookingId, folio }`                                  |
| `POST /bookings/{folio}/accept`       | A    | `{ allergiesConfirmed?: boolean }` (por omisión false) | `null`                                                      |
| `POST /bookings/{folio}/check-in`     | A    | `{ step }`                                             | `CheckInResult`                                             |
| `GET /allies/{allyId}/availability`   | P    | `?from=YYYY-MM-DD&to=YYYY-MM-DD`                       | `AllyAvailability`                                          |
| `GET /panel/ally/requests`            | A, M | `?allyId=` (solo administrador)                        | `{ pending, awaitingPayment, upcoming, history }` de `Item` |
| `GET /panel/ally/today`               | A, M | igual que antes                                        | igual, con `Item` ampliado                                  |
| `GET /ally/message-templates`         | A    | —                                                      | `MessageTemplate[]`                                         |
| `POST /ally/message-templates`        | A    | `TemplateBody`                                         | `201 { id }`                                                |
| `PUT /ally/message-templates/{id}`    | A    | `TemplateBody`                                         | `{ id }`                                                    |
| `DELETE /ally/message-templates/{id}` | A    | —                                                      | `null`                                                      |

### `POST /bookings` (P-05)

Cuerpo de antes más:

```json
{ "allergens": ["peanut"], "allergySeverity": "severe" }
```

Ambas opcionales (`[]` y `none`). Un código fuera de la lista → `422 validation_failed`.

### `POST /bookings/{folio}/accept` (P-05)

Si la solicitud tiene alérgenos y no llega `allergiesConfirmed: true` → `422 allergies_not_confirmed` con
`details = { allergens, allergySeverity }`; no se crea enlace de pago ni cambia nada. Con la confirmación se guarda
`allergies_confirmed_at` (= hora de aceptación) en la misma transición. Sin alérgenos, el campo se ignora.

### `POST /bookings/{folio}/check-in` (A-04)

Cuerpo `{ "step": "attendance" | "on_the_way" | "started" | "finished" }`. Respuesta:

```json
{
  "step": "on_the_way",
  "at": "2027-02-09T22:10:00.000Z",
  "checkIn": {
    "attendanceConfirmedAt": "…",
    "onTheWayAt": "…",
    "startedAt": null,
    "finishedAt": null
  }
}
```

Reglas (dominio, `Booking::checkIn`), en este orden:

1. Solo **el aliado de la reserva** (`403 forbidden` a cualquier otro, administrador incluido; `404` si no existe).
2. Estado: `attendance` solo con la reserva `confirmed`; los otros tres con `confirmed` o `completed` (el planificador la pasa a
   `completed` al llegar `endsAt` y el aliado aún puede marcar «Terminé») → si no, `422 invalid_transition`.
3. **Idempotente**: si el paso ya está marcado responde `200` con la hora original (no la reescribe).
4. **En orden**: `started` exige `on_the_way`; `finished` exige `started` → `422 check_in_out_of_order`. `attendance` es
   opcional y solo antes de «Voy en camino»; marcar «Voy en camino» la confirma también si faltaba.
5. **Ventana**: `on_the_way`, `started` y `finished` solo entre `startsAt − checkInOpensMinutesBefore` y
   `endsAt + checkInClosesMinutesAfter`; `attendance` solo antes de `endsAt` → `422 check_in_window_closed`.

Al marcar `on_the_way` el comensal recibe el correo «va en camino» (mejor esfuerzo).

### `GET /allies/{allyId}/availability` (formulario de reserva)

Pública. `404 not_found` si el aliado no existe o no es reservable (aprobado y publicado). Por omisión `from` = hoy (México) y
`to` = `from` + 60 días; más de 92 días o `to < from` → `422 validation_failed`.

```json
{
  "allyId": "uuid",
  "timezone": "America/Mexico_City",
  "from": "2027-01-10",
  "to": "2027-03-11",
  "earliestStartsAt": "2027-01-12T18:00:00.000Z",
  "maxEventsPerWeek": 3,
  "windows": [{ "isoWeekday": 3, "start": "12:00", "end": "24:00" }],
  "blockedDates": ["2027-01-20"],
  "busy": [{ "startsAt": "2027-01-15T01:00:00.000Z", "endsAt": "2027-01-15T05:00:00.000Z" }],
  "fullWeeks": ["2027-01-11"]
}
```

- `earliestStartsAt` = ahora + `minLeadTimeHours`. `windows` = horario semanal (hora local; lunes = 1). `blockedDates` = solo las
  del rango. `busy` = eventos que apartan la fecha (`accepted`, `confirmed`, `completed`, `settled`) sin ningún dato personal.
  `fullWeeks` = lunes (fecha local) de las semanas que ya llegaron a `maxEventsPerWeek`.
- Es informativa: **la API vuelve a validar todo al enviar la solicitud** (`ally_unavailable`, `slot_taken`…).

### `Item` del panel del aliado (A-02)

El `Item` de `GET /panel/ally/today` (docs/API-PANELS.md) y de `GET /panel/ally/requests` agrega:

```json
{
  "dinerLocale": "es",
  "notes": "Es un cumpleaños sorpresa",
  "dishes": [
    {
      "courseName": { "es": "Plato fuerte", "en": "Main" },
      "dishName": { "es": "Pesca del día", "en": "Catch of the day" }
    }
  ],
  "allergens": ["peanut"],
  "allergySeverity": "severe",
  "allergiesConfirmedAt": null,
  "attendanceConfirmedAt": null,
  "onTheWayAt": null,
  "startedAt": null,
  "finishedAt": null,
  "rejectionReason": null
}
```

`allergens`/`allergySeverity`, como `dietaryRestrictions`, solo llegan si el comensal dio el consentimiento de datos de salud (si
no: `[]` y `none`). `dishes` son los platillos elegidos, en el orden del paquete.

`GET /panel/ally/requests`: `pending` (solicitadas con plazo vigente, por plazo), `awaitingPayment` (aceptadas, por plazo de
pago), `upcoming` (confirmadas que aún no terminan, y las que ya iniciaron y no se marcaron terminadas dentro de la ventana; por
inicio) e `history` (todo lo demás, las 100 más recientes por inicio descendente). `GET /panel/ally/today` incluye en `upcoming`
también las que están en curso (iniciadas sin terminar dentro de la ventana).

### Plantillas de mensaje (A-02)

```
MessageTemplate = { id, purpose: "rejection", name, reasonCode: RejectionReason | null, body: { es, en }, createdAt, updatedAt }
TemplateBody    = { name, reasonCode: RejectionReason | null, body: { es, en } }
RejectionReason = unavailable | location | guests | menu | lead_time | other
```

- Solo el aliado dueño (`403` a otros roles; `404` si la plantilla es de otro aliado o no existe).
- `name` 1–80 caracteres; cada `body` hasta 500; al menos un idioma con texto; máximo 20 plantillas por aliado → si no,
  `422 validation_failed` (`details.field`).
- Ordenadas por nombre. Al rechazar, el panel elige una plantilla, rellena el motivo y el mensaje en el idioma del comensal
  (`dinerLocale`; si está vacío, el otro), y la persona lo edita antes de enviar. El motivo sigue viajando como
  `"<código>: <texto>"` (acuerdo 1 de API-PANELS.md) y **el texto se incluye en el correo de rechazo al comensal**.

## Recordatorios (A-04)

`bookings:send-reminders` (cada 5 minutos, `SendEventReminders`): para cada reserva `confirmed` que empieza en las próximas
`max(reminderHours)` horas, el **tramo vigente** es el menor `h` con `startsAt − ahora ≤ h`. Si ese tramo no se envió para esa
fecha de inicio, se registra en `booking_reminders (booking_id, hours_before, starts_at)` (llave primaria: idempotente aunque dos
procesos corran a la vez) y se manda el correo al comensal y al aliado. Los tramos más largos que ya pasaron no se envían tarde.
Reprogramar cambia `starts_at`, así que los tramos vuelven a correr para la nueva fecha. `bookings.reminder_sent_at` guarda la
hora del último recordatorio (informativo).

Contenido: el de `attendanceReminderHours` (24 h) le pide al aliado confirmar su asistencia en `/ally/today`; los menores a 24 h le
recuerdan marcar «Voy en camino». Al comensal: fecha, lugar y alergias registradas.

## A-03 Ganancias

Ya existían (F4) y se verificaron: fecha estimada de pago por reserva (`estimatedPayoutAt` = fin + `payoutDelayHours`, en pausa
con reclamación abierta), CSV `GET /panel/ally/earnings/export` y el correo al registrar una liquidación
(`AccountNotifier::payoutRegistered`). El estado de cuenta en PDF queda fuera.

## Implementación

| Capa         | Dónde                                                                                                                                                                                                                                                                               |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dominio      | `app/Domain/Booking/{Allergen,AllergySeverity,Allergies,CheckInStep,ReminderSchedule,RejectionCode,MessageTemplateDraft}.php`, `Booking::{request,accept,checkIn}`, `Domain/Rules/OperationsRules`                                                                                  |
| Aplicación   | `UseCases/Bookings/{CheckInBooking,GetAllyAvailability,ListMessageTemplates,SaveMessageTemplate,DeleteMessageTemplate}`, `SendEventReminders`, `UseCases/Panels/Ally/GetAllyRequests`; puertos `ReminderLog`, `MessageTemplateRepository`, `AllyAvailabilityReader`                 |
| Persistencia | `MySqlReminderLog`, `MySqlMessageTemplateRepository`, `MySqlAllyAvailabilityReader`, `BookingRowMapper`, `MySqlAllyPanelReader`                                                                                                                                                     |
| HTTP         | `routes/api/bookings.php`, `routes/api/panels.php` (`requests`), `Controllers/Api/V1/Bookings/{BookingCheckInController,MessageTemplatesController,AllyAvailabilityController}`, `Controllers/Api/V1/Panels/AllyRequestsController`                                                 |
| Front        | `src/domain/booking/operations.ts`, `src/application/ports/booking-operations.ts`, `src/infrastructure/api/api-booking-operations.ts`, `src/components/booking-form.tsx`, `src/components/booking/*`, `src/components/panel/*`, páginas `/ally/{today,requests,requests/templates}` |
