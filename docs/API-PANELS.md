# Contrato de la API — Paneles (administración y aliados)

Complementa [API.md](API.md) (mismas reglas generales: sobre `{ data }` / `{ error }`, fechas ISO‑8601 UTC con milisegundos,
dinero en **centavos enteros**, nunca se omiten claves). Lo implementa `routes/api/panels.php` (back) y lo consume
`src/infrastructure/api/panels/**` (front). Todas las rutas van bajo `/api/v1/panel/...` y exigen sesión (`auth:sanctum`).

## Reglas comunes

- **Autorización**: la decide el caso de uso (no el controlador). `/panel/admin/*` → solo `admin` (`403 forbidden` para cualquier
  otro rol). `/panel/ally/*` → el aliado dueño del perfil; el administrador puede consultar a cualquier aliado con `?allyId=<uuid>`.
  Un aliado que manda el `allyId` de otro → `403 forbidden`; una cuenta sin perfil de aliado (y sin `allyId`) → `404 not_found`.
  Un comensal o editor → `403 forbidden`.
- **Fechas de filtro**: `from` y `to` son fechas **locales de México** `YYYY-MM-DD` (inclusivas): el intervalo real es
  `[from 00:00, to + 1 día 00:00)` en `America/Mexico_City`, convertido a UTC. `to < from` o un rango de más de 731 días →
  `422 validation_failed`.
- **Tablas paginadas**: `page` (desde 1, por omisión 1), `perPage` (1–100, por omisión 25), `q` (búsqueda libre, se recorta;
  máx. 100 caracteres; sin distinguir mayúsculas), `sort` (clave de la tabla), `dir` (`asc` | `desc`). Las listas separadas por
  comas (`status=requested,accepted`) admiten varios valores. Un valor fuera de la lista permitida → `422 validation_failed`.
  Respuesta: `{ "items": [...], "total": <filas que cumplen los filtros>, "page": n, "perPage": n }`. El orden siempre se
  desempata por id para que la paginación sea estable.
- **CSV**: `GET …/export` con los mismos filtros (sin `page`/`perPage`), hasta 10 000 filas, `text/csv; charset=utf-8`, empieza
  con BOM (`\xEF\xBB\xBF`), `Content-Disposition: attachment; filename="chefconnect-<tabla>-<AAAAMMDD>.csv"`. Montos en pesos con
  dos decimales (`6396.00`), fechas en hora local de México (`2027-01-10 12:00`), celdas protegidas contra fórmulas
  (`App\Application\Csv\Csv`). Responde el binario aunque el cliente mande `Accept: application/json` (acuerdo 6 de API.md).
- Tasas (`acceptanceRate`) entre 0 y 1 con 4 decimales; minutos con 1 decimal; calificaciones con 2 decimales; `null` cuando no
  hay base para calcularlas (división entre cero). Un decimal exacto puede llegar sin fracción (`5` en lugar de `5.0`, `1` en
  lugar de `1.0`): el cliente los trata como `number`.
- **Validación antes que autorización**: los parámetros se validan primero (`422`) y después el caso de uso decide el permiso
  (`403`/`404`). Con parámetros válidos, quien no tiene permiso siempre recibe `403`.
- En las tablas, si solo llega una de las dos fechas (`from` o `to`), el periodo abarca 731 días desde (o hasta) ella.

Tipos reutilizados abajo:

```
Actor      = { "id": uuid, "fullName": string, "role": "diner"|"ally"|"admin"|"editor" }
Localized  = { "es": string, "en": string }
```

## Administración (`/panel/admin/*`, solo `admin`)

### `GET /panel/admin/overview?from&to`

KPIs del periodo (por omisión, los últimos 30 días locales que terminan hoy) y del periodo anterior de la misma duración (para
la variación de las tarjetas).

```json
{
  "range": { "from": "2027-01-01", "to": "2027-01-30" },
  "previousRange": { "from": "2026-12-02", "to": "2026-12-31" },
  "current": Kpis,
  "previous": Kpis,
  "byZone": [{ "zoneId": uuid, "zoneSlug": "sayulita", "zoneName": "Sayulita", "requests": 3, "paid": 2, "gmv": 1560000 }],
  "byAllyType": [{ "type": "chef", "requests": 3, "paid": 2, "gmv": 1560000 }],
  "supply": { "approvedAllies": 5, "publishedAllies": 4, "pendingApplications": 1 }
}
```

`Kpis`:

| Clave                           | Cálculo                                                                                                 |
| ------------------------------- | ------------------------------------------------------------------------------------------------------- |
| `requests`                      | Reservas **creadas** en el periodo (cohorte del embudo)                                                 |
| `accepted`                      | De esa cohorte, las que el aliado aceptó (`accepted_at` no nulo)                                        |
| `paid`                          | De esa cohorte, las pagadas (`paid_at` no nulo)                                                         |
| `completed`                     | De esa cohorte, las realizadas (`completed_at` no nulo)                                                 |
| `gmv`                           | Σ `total` de las reservas con `paid_at` en el periodo (centavos)                                        |
| `commission`                    | Σ `commission` de las reservas con `paid_at` en el periodo que no terminaron canceladas/reembolsadas    |
| `acceptanceRate`                | De la cohorte: aceptadas ÷ (aceptadas + rechazadas + vencidas sin aceptar); `null` si el divisor es 0   |
| `avgResponseMinutes`            | De la cohorte: media de `accepted_at − created_at` (aceptadas) y `updated_at − created_at` (rechazadas) |
| `expired`                       | De la cohorte, en estado `expired`                                                                      |
| `cancelled`                     | Reservas con `cancelled_at` en el periodo                                                               |
| `claims`                        | Reclamaciones creadas en el periodo                                                                     |
| `claimsPer100`                  | `claims` ÷ reservas con `completed_at` en el periodo × 100; `null` si no hubo realizadas                |
| `refundsCount`, `refundsAmount` | Reembolsos creados en el periodo que no fallaron (cuenta y Σ centavos)                                  |
| `averageRating`, `reviews`      | Media y cuenta de las reseñas creadas en el periodo (visibles y ocultas)                                |

`byZone` y `byAllyType` usan la cohorte (`requests`, `paid`) y `gmv` por `paid_at`, ordenados por `requests` desc. `supply` es la
foto actual (no depende del periodo): aliados `approved`, de ellos con `published_at`, y solicitudes `pending`.

### `GET /panel/admin/timeseries?metric&from&to&granularity`

| Parámetro     | Valores                                                                                                                                                                                                                    |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `metric`      | `requests` (por `created_at`), `paid` (cuenta por `paid_at`), `gmv` y `commission` (centavos por `paid_at`), `completed` (por `completed_at`), `cancelled` (por `cancelled_at`), `claims` (reclamaciones por `created_at`) |
| `granularity` | `day` (por omisión) · `week` (semanas que empiezan en lunes) · `month`                                                                                                                                                     |

```json
{
  "metric": "gmv",
  "granularity": "week",
  "from": "2027-01-01",
  "to": "2027-01-30",
  "points": [
    { "bucket": "2026-12-28", "value": 780000 },
    { "bucket": "2027-01-04", "value": 0 }
  ]
}
```

`bucket` es la fecha local del inicio del periodo (`YYYY-MM-DD`; semana = su lunes, mes = día 1). Están **todos** los periodos del
rango, en orden, con `0` si no hubo nada. Más de 400 puntos → `422 validation_failed`.

### `GET /panel/admin/queue`

Cola de trabajo con antigüedad y plazo de atención (SLA):

```json
{
  "items": [{
    "kind": "ally_application" | "claim" | "payment_anomaly" | "refund" | "payout",
    "id": "uuid (aliado, reclamación, pago, reembolso o aliado a liquidar)",
    "reference": "folio o nombre del aliado",
    "title": "nombre del aliado / tipo de reclamación / anomalía / motivo",
    "detail": "string | null",
    "amount": 780000,
    "since": "2027-01-09T18:00:00.000Z",
    "ageHours": 24.0,
    "slaHours": 24,
    "overdue": true
  }],
  "counts": { "ally_application": 1, "claim": 1, "payment_anomaly": 0, "refund": 2, "payout": 1 }
}
```

| `kind`             | Origen                                                  | `since`                                               | `amount`                        | SLA (h) |
| ------------------ | ------------------------------------------------------- | ----------------------------------------------------- | ------------------------------- | ------- |
| `ally_application` | aliados `pending`                                       | alta del perfil                                       | `null`                          | 72      |
| `claim`            | reclamaciones `open`                                    | creación                                              | `null`                          | 24      |
| `payment_anomaly`  | pagos con anomalía sin reembolso en curso               | creación del pago                                     | monto pagado                    | 24      |
| `refund`           | reembolsos `pending`                                    | creación                                              | monto                           | 48      |
| `payout`           | un renglón por aliado con liquidaciones que ya proceden | la más antigua: fin del servicio + `payoutDelayHours` | bruto − cargos pendientes (≥ 0) | 24      |

`ageHours` = horas desde `since` (1 decimal); `overdue` = `ageHours ≥ slaHours`. Orden: vencidos primero, luego por `since`
ascendente (empate: `kind`, `id`). Qué lleva cada `kind` en `reference` / `title` / `detail`:

| `kind`             | `reference`               | `title`                                                   | `detail`                             |
| ------------------ | ------------------------- | --------------------------------------------------------- | ------------------------------------ |
| `ally_application` | nombre público del aliado | tipo de aliado (`chef`, `mixologist`, `sommelier`)        | `"<nombre de la cuenta> · <correo>"` |
| `claim`            | folio                     | tipo de reclamación (`noncompliance`, `health`, `damage`) | descripción                          |
| `payment_anomaly`  | folio                     | código de la anomalía (`amount_mismatch`, …)              | nombre del comensal                  |
| `refund`           | folio                     | motivo guardado (p. ej. `cancelled_by_diner:full`)        | nombre del comensal                  |
| `payout`           | nombre del aliado         | nombre del aliado                                         | folios separados por `", "`          |

Los SLA viven en `App\Application\UseCases\Panels\Admin\QueueKind::slaHours()` (objetivos de operación, no reglas de negocio).

### Tablas

| Ruta (`GET`)            | Filtros                                                                                                                                                      | `q` busca en                                           | `sort` (primero = por omisión)                             |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------ | ---------------------------------------------------------- |
| `/panel/admin/bookings` | `status` (lista de `BookingStatus`), `allyType`, `zone` (slug), `allyId`, `dinerId`, `from`/`to` sobre `dateField` = `startsAt` (por omisión) \| `createdAt` | folio, nombre y correo del comensal, nombre del aliado | `createdAt` desc, `startsAt`, `total`, `folio`, `status`   |
| `/panel/admin/allies`   | `status` (lista de `AllyStatus`), `type`, `published` (`true`\|`false`), `zone`                                                                              | nombre público, slug, correo y nombre de la cuenta     | `name` asc, `createdAt`, `rating`, `completed`, `warnings` |
| `/panel/admin/users`    | `role` (lista)                                                                                                                                               | nombre, correo, teléfono                               | `createdAt` desc, `name`, `email`, `role`                  |
| `/panel/admin/refunds`  | `status` (`pending`,`executed`,`failed`), `from`/`to` sobre `created_at`                                                                                     | folio, comensal, motivo                                | `createdAt` desc, `amount`, `executedAt`                   |
| `/panel/admin/payouts`  | `allyId`, `from`/`to` sobre `paid_at`                                                                                                                        | aliado, referencia, folio                              | `paidAt` desc, `amount`                                    |
| `/panel/admin/claims`   | `status` (`open`,`resolved`), `type`                                                                                                                         | folio, descripción, comensal, aliado                   | `createdAt` desc, `resolvedAt`                             |
| `/panel/admin/reviews`  | `visible` (`true`\|`false`), `rating` (1–5), `allyId`                                                                                                        | comentario, aliado, autor                              | `createdAt` desc, `rating`                                 |
| `/panel/admin/audit`    | `action` (exacta o prefijo terminado en `.`, p. ej. `booking.`), `entity`, `actorId`, `from`/`to`                                                            | acción, `entity_id`, nombre del actor                  | `createdAt` desc                                           |

Filas (`items[]`):

```
bookings: { id, folio, status, createdAt, startsAt, endsAt, guests, total, commission, allyPayout, acceptanceDeadline,
            paymentDeadline|null, paidAt|null, cancelledAt|null, cancelledBy: "diner"|"ally"|null,
            diner: { id, fullName, email }, ally: { id, displayName, slug, type },
            package: { id, name: Localized }, zone: { id, slug, name }, hasOpenClaim: bool, hasReview: bool }
allies:   { allyId, userId, displayName, slug, type, status, published: bool, publishedAt|null, approvedAt|null, createdAt,
            email, phone, warnings, zones: [nombre…], hasPayoutAccount: bool, rating: float|null, reviews,
            requests (todas sus reservas), completed (completed + settled), acceptanceRate: float|null }
users:    { id, fullName, email, phone, role, locale, emailVerified: bool, createdAt, allyId|null, bookings (como comensal) }
refunds:  { id, bookingId, folio, dinerName, allyName, paymentId|null, amount, allyCharge, reason,
            status: "pending"|"executed"|"failed", cancelledBy|null, gatewayFeeBorneBy: "diner"|"ally"|"platform"|null,
            createdAt, executedAt|null, executedByName|null }
payouts:  { id, allyId, allyName, amount, paidAt, transferReference, folios: [string], registeredByName|null, createdAt }
claims:   { id, bookingId, folio, type, status, description, resolution|null, openedByName, allyName, evidencePaths: [string],
            createdAt, resolvedAt|null, resolvedByName|null }
reviews:  { id, bookingId, folio, allyId, allyName, reviewerName, rating, comment|null, visible: bool, createdAt }
audit:    { id: int, actor: Actor|null, action, entity, entityId|null, detail: object, createdAt }
```

Exportación CSV: `GET /panel/admin/{bookings|allies|users|refunds|payouts|claims|reviews|audit}/export` (mismos filtros).

### `GET /panel/admin/bookings/{folio}/timeline`

`{folio}` acepta el folio o el UUID de la reserva (acuerdo 1). `404 not_found` si no existe.

```json
{
  "booking": { "id": uuid, "folio": "CCMX-…", "status": "completed" },
  "events": [{ "at": ISO, "kind": "booking.requested", "actor": Actor|null, "detail": {} }]
}
```

| `kind`                                  | Origen y `detail`                                                                                                                                           |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `booking.requested`                     | `created_at`; actor = comensal; `{ guests, total }`                                                                                                         |
| `booking.accepted`                      | `accepted_at`; actor = usuario del aliado                                                                                                                   |
| `booking.rejected`                      | `updated_at` si está `rejected`; actor = usuario del aliado; `{ reason }`                                                                                   |
| `booking.expired`                       | `updated_at` si está `expired`; sin actor                                                                                                                   |
| `booking.paid`                          | `paid_at`                                                                                                                                                   |
| `booking.completed` / `booking.settled` | `completed_at` / `settled_at`                                                                                                                               |
| `booking.cancelled`                     | `cancelled_at`; `{ cancelledBy }`                                                                                                                           |
| `payment`                               | cada pago: `created_at`; `{ paymentId, providerPaymentId, status, amount, anomaly }`                                                                        |
| `refund.created` / `refund.executed`    | reembolsos: `created_at` / `executed_at` (actor = quien lo ejecutó); `{ refundId, amount, allyCharge, reason, status }`                                     |
| `claim.opened` / `claim.resolved`       | `created_at` (actor = quien la abrió) / `resolved_at` (actor = quien resolvió); `{ claimId, type, description \| resolution }`                              |
| `review`                                | `created_at`; actor = autor; `{ reviewId, rating, comment, visible }`                                                                                       |
| `payout`                                | liquidación que incluye la reserva: `paid_at`; actor = quien la registró; `{ payoutId, amount, transferReference }`                                         |
| `audit`                                 | bitácora con `entity = 'booking'` y `entity_id` = folio o id, o de su reclamación (`claim`) o reseña (`review`); actor = quien actuó; `{ action, …detail }` |

Orden: `at` ascendente (empate: el orden de la tabla).

### `PUT /panel/admin/users/{id}/role`

Cuerpo `{ "role": "diner" | "ally" | "admin" | "editor" }` → `{ "id", "role", "previousRole" }`.

- Solo `admin`; **nadie puede cambiar su propio rol** (`403 forbidden`). Usuario inexistente → `404 not_found`; rol inválido →
  `422 validation_failed`.
- Si el rol no cambia, responde igual y no escribe nada. Si cambia, lo guarda y registra en la bitácora `user.role_change`
  (`entity = 'user'`, `entity_id` = id, `detail = { from, to }`) en la misma transacción. El cambio rige desde la siguiente
  petición (el rol se lee del usuario en cada una).
- `editor` requiere la migración que amplía el CHECK de `users.role` (`2026_12_11_000001_allow_editor_role`, del frente del CMS).
- Bitácora de la línea de tiempo: el área de reservas solo registra en `audit_log` las cancelaciones hechas por el administrador
  (`booking.cancel` / `booking.force_majeure`), los reembolsos, las anomalías y las reclamaciones; una cancelación del comensal o
  del aliado aparece como `booking.cancelled` (con `cancelledBy`) pero sin renglón `audit`.

## Aliado (`/panel/ally/*`)

`allyId` (opcional) solo para el administrador. Los textos de reserva visibles para el aliado respetan RF-08: la restricción
alimentaria solo se entrega si el comensal dio su consentimiento de datos sensibles.

### `GET /panel/ally/today`

```json
{
  "allyId": uuid, "displayName": "Mariana Ortega", "status": "approved", "published": true,
  "pending": [Item],          // requested con plazo de aceptación vigente, por plazo ascendente
  "awaitingPayment": [Item],  // accepted, por plazo de pago ascendente
  "upcoming": [Item],         // confirmed que empiezan en los próximos 30 días, por inicio ascendente
  "tasks": [{ "key": "bio_too_short" }]
}
Item = { bookingId, folio, status, startsAt, endsAt, guests, packageName: Localized, dinerName, zoneName, address,
         total, allyPayout, dietaryRestrictions: string|null, acceptanceDeadline, paymentDeadline|null }
```

`tasks[].key`: los `PublishIssue` de la lista de verificación (`bio_too_short`, `bio_too_long`, `missing_gallery_photos`,
`package_count_out_of_range`, `no_zones`, `no_payout_account`, `no_availability`), `invalid_packages` si hay paquetes mal armados,
`publish` si está aprobado, listo y sin publicar, y `hidden` si el equipo lo ocultó.

### `GET /panel/ally/calendar?from&to`

Rango obligatorio de máximo 100 días.

```json
{
  "timezone": "America/Mexico_City",
  "events": [{ "bookingId", "folio", "status", "startsAt", "endsAt", "guests", "packageName": Localized, "dinerName", "zoneName" }],
  "windows": [{ "isoWeekday": 1, "start": "10:00", "end": "24:00" }],
  "blockedDates": ["2027-01-12"]
}
```

`events`: reservas `requested`, `accepted`, `confirmed`, `completed` y `settled` que se empalman con el rango. `blockedDates`: solo
las del rango.

### `GET /panel/ally/earnings?from&to`

Estado de cuenta. `from`/`to` (opcionales) filtran por fecha del servicio.

```json
{
  "payoutDelayHours": 48,
  "summary": { "gross": 1560000, "commission": 280800, "allyPayout": 1279200, "pendingCharges": 0,
               "paid": 639600, "pending": 639600, "nextPayoutAt": ISO|null },
  "items": [{ "bookingId", "folio", "status", "startsAt", "endsAt", "packageName": Localized, "guests", "total", "commission",
              "allyPayout", "payoutStatus": "scheduled"|"waiting"|"in_review"|"due"|"paid",
              "estimatedPayoutAt": ISO|null, "payoutId": uuid|null, "paidAt": ISO|null }],
  "charges": [{ "refundId", "folio", "amount", "createdAt", "settled": bool }],
  "payouts": [{ "id", "amount", "paidAt", "transferReference", "folios": [string] }]
}
```

- `items`: reservas pagadas (`confirmed`, `completed`, `settled`), por inicio descendente. `payoutStatus`: `scheduled` (aún no se
  realiza), `waiting` (realizada; corre el plazo de `payoutDelayHours`), `in_review` (reclamación abierta: pago en pausa), `due`
  (ya procede), `paid` (liquidada). `estimatedPayoutAt` = fin del servicio + `payoutDelayHours` (null si ya se pagó).
- `charges`: cargos al aliado por cancelar (comisión de la pasarela), `settled` = ya descontado en una liquidación.
- `summary`: `gross`/`commission`/`allyPayout` suman `items`; `pendingCharges` = cargos sin descontar; `paid` = Σ liquidaciones
  recibidas (del rango si lo hay); `pending` = Σ `allyPayout` de los `items` no liquidados; `nextPayoutAt` = la menor
  `estimatedPayoutAt` futura o vencida de los no liquidados sin reclamación.
- Si solo llega una de las dos fechas, el periodo abarca 365 días hasta `to` (o hasta hoy).
- `GET /panel/ally/earnings/export?from&to`: CSV de `items` (`folio, fecha_servicio, paquete, invitados, total_mxn, comision_mxn,
neto_mxn, estado_pago, fecha_estimada_pago, fecha_pago`), archivo `chefconnect-earnings-<AAAAMMDD>.csv`.

### `GET /panel/ally/stats?from&to`

Por omisión, los últimos 90 días. Cohorte: reservas creadas en el periodo.

```json
{
  "range": { "from", "to" },
  "requests": 10, "accepted": 8, "rejected": 1, "expired": 1, "completed": 6, "cancelledByAlly": 0, "cancelledByDiner": 1,
  "acceptanceRate": 0.8, "avgResponseMinutes": 95.5,
  "rating": { "average": 4.8, "count": 5 },
  "earnings": 3837600,
  "benchmark": { "acceptanceRate": 0.75, "avgResponseMinutes": 120.0, "averageRating": 4.6 },
  "rejectionReasons": [{ "reason": "unavailable", "count": 1 }]
}
```

`earnings` = Σ `allyPayout` de reservas realizadas (`completed_at` en el periodo). `rating` = reseñas **visibles** creadas en el
periodo. `benchmark` = lo mismo para todos los aliados del mismo tipo (sin el aliado) en el periodo. `rejectionReasons`: el prefijo antes de `:` del motivo de rechazo (el front manda
`"<código>: <texto>"`, ver «Acuerdos»); `other` si no tiene prefijo.

### `GET /panel/ally/reviews?page&perPage&rating`

```json
{
  "items": [{ "id", "folio", "reviewerName": "Valeria M.", "rating": 5, "comment": "…", "visible": true, "createdAt" }],
  "total": 5, "page": 1, "perPage": 25,
  "summary": { "average": 4.8, "count": 5, "distribution": { "1": 0, "2": 0, "3": 0, "4": 1, "5": 4 } }
}
```

Más recientes primero. `reviewerName` = nombre + inicial del apellido (privacidad). `summary` cuenta solo las visibles (lo que ve
el público).

## Acuerdos con el cliente (front)

1. **Motivo de rechazo**: el panel del aliado manda `POST /bookings/{folio}/reject` con `reason = "<código>: <texto>"`, código de
   `unavailable`, `location`, `guests`, `menu`, `lead_time`, `other` (texto opcional salvo en `other`). Las estadísticas agrupan
   por ese código.

## Implementación (back-end)

| Capa                                      | Dónde                                                                                                                                                                                                                                                                                                                                                                                             |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Rutas                                     | `backend/routes/api/panels.php`                                                                                                                                                                                                                                                                                                                                                                   |
| Lectores (puertos) y modelos de lectura   | `app/Application/ReadModels/Panels/` (`AdminPanelReader`, `AllyPanelReader`, `BookingCohortReader`, `DateRange`, `PageRequest`, `Page`, `TableFilters`, `AdminTable`, filas…)                                                                                                                                                                                                                     |
| Casos de uso (autorización aquí)          | `app/Application/UseCases/Panels/Admin/` (`GetAdminOverview`, `GetAdminTimeseries`, `GetWorkQueue`, `ListAdminTable`, `GetBookingTimeline`, `ChangeUserRole` + puerto `UserRoleStore`, `AdminTableCsv`), `app/Application/UseCases/Panels/Ally/` (`AllyPanelAccess`, `GetAllyToday`, `GetAllyCalendar`, `GetAllyEarnings`, `AllyEarningsCsv`, `GetAllyStats`, `ListAllyReviews`), `CohortMetrics` |
| Persistencia (solo lectura, salvo el rol) | `app/Infrastructure/Persistence/Panels/` (`MySqlAdminPanelReader`, `MySqlAllyPanelReader`, `MySqlBookingCohortReader`, `MySqlUserRoleStore`, `PanelSql`)                                                                                                                                                                                                                                          |
| HTTP                                      | `app/Http/Controllers/Api/V1/Panels/`, `app/Http/Requests/Panels/`, `app/Http/Presenters/Panels/`                                                                                                                                                                                                                                                                                                 |
| Enlaces                                   | `app/Providers/PanelsServiceProvider.php`                                                                                                                                                                                                                                                                                                                                                         |
| Pruebas                                   | `tests/Feature/Panels/`, `tests/Integration/Panels/`                                                                                                                                                                                                                                                                                                                                              |

Las series y los periodos se agrupan en PHP con `MexicoTime` (no con `CONVERT_TZ`, que depende de las tablas de zonas de MySQL).
`UserRoleStore` usa la misma conexión que `UnitOfWork`: el cambio de rol y su renglón de bitácora van en una sola transacción.

## Implementación (front)

| Pieza                                                     | Dónde                                                                                                                                                         |
| --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Puerto y tipos (`Panels`, filas, KPIs, motivo de rechazo) | `src/application/read-models/panels.ts`                                                                                                                       |
| Adaptador HTTP y reconstrucción de fechas/montos          | `src/infrastructure/api/panels/api-panels.ts`, `revive-panels.ts` (pruebas con `fetch` falso en `api-panels.test.ts`)                                         |
| Contenedor                                                | `AppContainer.panels` (`ApiPanels`)                                                                                                                           |
| Descargas CSV                                             | `GET /api/panel/export/{tabla}` (y `/api/panel/export/earnings`): verifica sesión y rol y reenvía el archivo de la API                                        |
| Estado de tablas en la URL                                | `page`, `perPage`, `sort`, `dir`, `q`, `from`, `to`, filtros y `hide` (columnas ocultas) con `nuqs`; el servidor los valida en `src/web/panel/table-query.ts` |
| Acciones nuevas                                           | `src/web/actions/panel.ts`: aceptar/rechazar con motivo (`"<código>: <texto>"`), cambio de rol y cancelación desde el detalle de una reserva                  |

## Vista del administrador sobre el panel de un aliado y asistencia sin confirmar

Dos pendientes de los paneles: el administrador ve, en **solo lectura**, «Hoy», «Calendario», «Ganancias» y «Reseñas» de
cualquier aliado, y la cola de trabajo avisa cuando un aliado no confirma su asistencia cerca del evento.

### `GET /panel/ally/summary?allyId=` (nuevo)

De quién es un panel, sin más lecturas. Misma autorización que el resto de `/panel/ally/*` (`AllyPanelAccess`): el
administrador con `allyId` (cualquier estado del aliado), el aliado el suyo (sin `allyId` o con el propio), `403 forbidden`
a otro aliado, a un comensal o a un editor, `404 not_found` si el aliado no existe, `422 validation_failed` si `allyId` no es
un UUID.

```json
{
  "allyId": "uuid",
  "displayName": "Mariana Ortega",
  "type": "chef",
  "status": "approved",
  "published": true,
  "publishedAt": "2026-12-07T19:16:42.863Z"
}
```

`published` = `publishedAt` no nulo (igual que en `today`). Se verificó que `today`, `requests`, `calendar`, `earnings`,
`earnings/export`, `stats` y `reviews` ya aceptaban `?allyId=` para el administrador; la prueba de autorización ahora cubre
también `summary` y `requests`. Las acciones (aceptar, rechazar, check-in) siguen siendo solo del aliado: la vista del
administrador no las ofrece.

### `GET /panel/admin/queue`: tipo `attendance_unconfirmed` (cambio)

- Cada renglón agrega al **final** `"startsAt": ISO | null`: el inicio del evento, solo en `attendance_unconfirmed` (`null`
  en los demás tipos). `counts` agrega la clave `attendance_unconfirmed` (siempre están todos los tipos).
- Origen: reservas `confirmed` con `attendance_confirmed_at` nulo que empiezan a más tardar en `ahora + attendanceAlertHours`
  y aún no terminan (`ends_at > ahora`). Salen de la cola al confirmarse la asistencia (o al marcar «Voy en camino», que la
  confirma), al cancelarse o al terminar el evento.

| Campo       | Valor                                                                                       |
| ----------- | ------------------------------------------------------------------------------------------- |
| `id`        | id de la reserva                                                                            |
| `reference` | folio                                                                                       |
| `title`     | nombre público del aliado                                                                   |
| `detail`    | `"<correo del aliado> · <teléfono>"` (para contactarlo)                                     |
| `amount`    | `null`                                                                                      |
| `since`     | `startsAt − attendanceAlertHours`                                                           |
| `slaHours`  | `attendanceAlertHours`: el pendiente **vence al empezar el evento** (`ageHours ≥ slaHours`) |
| `startsAt`  | inicio del evento                                                                           |

`attendanceAlertHours` (por omisión **12**) vive en `App\Domain\Rules\OperationsRules` y se ajusta con la variable de
entorno `ATTENDANCE_ALERT_HOURS` de la API. Debe ir entre 1 y `attendanceReminderHours` (el aviso no puede llegar antes del
recordatorio de 24 h que pide la confirmación); si solo se configura un `ATTENDANCE_REMINDER_HOURS` menor a 12, el aviso
baja a ese mismo valor. Todavía no se publica en `GET /meta`. `QueueKind::slaHours(OperationsRules)` recibe ahora las reglas
de operación por este tipo.

### Aviso al equipo por correo (nuevo)

`php artisan bookings:alert-unconfirmed-attendance` (planificador, cada 5 minutos, sin encimarse) manda **un** correo al
buzón del equipo (`SUPPORT_EMAIL`) por cada reserva que entra a la cola como `attendance_unconfirmed`: aliado, contacto,
comensal, hora del evento y enlace a `/es/admin/bookings/<folio>`. Va por la bandeja de salida de siempre (`Mailer`); en
`/admin/emails` queda como `operations.attendanceUnconfirmed`. Idempotente por reserva y fecha de inicio con la tabla
`attendance_alerts (booking_id, starts_at, alerted_at)` (llave primaria; migración
`2026_12_13_600001_create_attendance_alerts_table`): se aparta y luego se envía, así que un correo caído se pierde (la cola
sigue mostrando el pendiente) pero nunca se duplica; reprogramar la reserva vuelve a avisar para la nueva fecha.

### Front

- Rutas `/admin/allies/<allyId>/{today,calendar,earnings,reviews}` (`/admin/allies/<allyId>` lleva a `today`), con el marco y
  la navegación de administración. El diseño `admin/allies/[allyId]/layout.tsx` pone la barra «Viendo el panel de … · solo
  lectura · Volver a aliados» y las pestañas, y completa el título de la pestaña con el nombre del aliado («Hoy · Mariana
  Ortega · Administración · ChefConnectMX»); migas: Administración › Aliados › Panel del aliado › Hoy. Desde
  `/admin/allies`, la acción «Ver panel» de cada aliado aprobado u oculto.
- Las cuatro pantallas son los mismos componentes que usa el aliado (`src/components/panel/ally-views/*`), con un
  `AllyPanelViewer` (`{ kind: 'ally' }` o `{ kind: 'admin', allyId }`) que decide el alcance de las lecturas (`?allyId=`), los
  enlaces (detalle de reserva en `/admin/bookings/<folio>`) y el modo de solo lectura: sin aceptar, rechazar, check-in ni
  enlaces a las pantallas de edición del aliado; el filtro de periodo y la descarga CSV (de ese aliado) sí quedan.
- Por qué rutas propias y no un parámetro en `/ally/*`: el marco, la navegación, las migas y la guardia del aliado
  (`requireStudio`, rol `ally`) quedan intactos; la vista del administrador vive bajo su propio diseño y guardia
  (`requireUser(['admin'])` + `requireAdminAllyView`) y no hereda acciones ni enlaces del aliado por accidente.
- La cola muestra el nuevo tipo con su filtro, «<aliado> no ha confirmado su asistencia · evento: <fecha>», el contacto y
  «Ver reserva». La insignia de «Cola de trabajo» suma ahora los contadores de la cola (`GET /panel/admin/queue`), así
  coincide con lo que se ve al abrirla.

| Pieza                  | Dónde                                                                                                                                                                                       |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Regla                  | `app/Domain/Rules/OperationsRules.php` (`attendanceAlertHours`), `BusinessRules::fromOverrides`, `config/chefconnect.php`                                                                   |
| Casos de uso           | `UseCases/Panels/Ally/GetAllySummary`, `UseCases/Panels/Admin/{GetWorkQueue,QueueKind,QueueItem,AlertUnconfirmedAttendance}` + puertos `AttendanceAlertLog`, `OperationsNotifier`           |
| Lectura y persistencia | `AdminPanelReader::unconfirmedAttendance` (`MySqlAdminPanelReader`), `ReadModels/Panels/UnconfirmedAttendance`, `MySqlAttendanceAlertLog`                                                   |
| Correo y comando       | `Infrastructure/Mail/EmailOperationsNotifier`, `Console/Commands/AlertUnconfirmedAttendanceCommand`, `routes/console.php`                                                                   |
| HTTP                   | `routes/api/panels.php` (`summary`), `AllyPanelController::summary`, `AllyPanelPresenter::summary`, `AdminPanelPresenter::queue`                                                            |
| Pruebas (API)          | `tests/Unit/Domain/Rules/OperationsRulesTest`, `tests/Feature/Panels/{AttendanceQueueTest,AttendanceAlertsTest}`, `AllyPanelEndpointsTest` (resumen), `AdminDashboardEndpointsTest` (forma) |
| Front                  | `src/components/panel/ally-views/*`, `src/web/panel/admin-ally-view.ts`, `src/app/[locale]/admin/allies/[allyId]/**`, `src/app/[locale]/admin/queue/page.tsx`                               |
| Pruebas (front)        | `src/infrastructure/api/panels/api-panels.test.ts` (resumen con `allyId`, 404/403, cola con `startsAt`)                                                                                     |
