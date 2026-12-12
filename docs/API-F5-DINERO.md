# Contrato de la API — F5 · Dinero y riesgo

Complementa [API.md](API.md) (mismas reglas generales: sobre `{ data }` / `{ error }`, fechas ISO‑8601 UTC con milisegundos,
dinero en **centavos enteros**, nunca se omiten claves). Cubre cuatro funciones de la investigación de marketplaces
(`docs/research/01-marketplaces.md` §4.3):

| #    | Función                         | Back (Laravel)                                                                                                      | Front (Next.js)                                                         |
| ---- | ------------------------------- | ------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| M-03 | Reclamaciones con evidencia     | `UseCases/Claims/*`, `Domain/Booking/ClaimResolutionPolicy`, `MySqlClaimReader`                                     | detalle de la reserva (comensal), `/ally/claims`, `/admin/claims`       |
| M-04 | Contracargos y disputas         | `UseCases/Disputes/*`, `Domain/Risk/Dispute*`, `ChargebackTopicReader`, `*ChargebackGateway`                        | `/admin/disputes`                                                       |
| M-06 | Antifraude de CLABE             | `UseCases/PayoutRisk/*`, `UseCases/Studio/SetPayoutAccount`, `Domain/Risk/{PayoutGate,Clabe*}`                      | `/admin/payouts` (estado y lista de bloqueo), aviso en `/ally/earnings` |
| M-07 | Bandeja de salida transaccional | `Infrastructure/Mail/{EmailDeliveryStore,DeliverEmail,EmailKind,LaravelMailer}`, `UseCases/Support/EmailDeliveries` | `/admin/emails`                                                         |

Rutas: `backend/routes/api/money-risk.php` (y `dev-risk.php` para desarrollo). Enlaces: `App\Providers\RiskServiceProvider`.
Reglas configurables: `App\Domain\Rules\RiskRules` ← `config/chefconnect.php` → `risk` (variables `CLAIM_ALLY_RESPONSE_HOURS`,
`CLAIM_EVIDENCE_MAX_FILES`, `DISPUTE_RESPONSE_DAYS`, `CLABE_CHANGE_HOLD_HOURS`, `CLABE_VELOCITY_MAX_CHANGES`) y `mail`
(`MAIL_MAX_ATTEMPTS`, `MAIL_BACKOFF_SECONDS`, `MAIL_MAX_BACKOFF_SECONDS`).

Códigos de error nuevos (con mensaje en `messages/{es,en}.json`): `payout_on_hold`, `payout_blocked`, `clabe_blocked`,
`claim_response_closed`, `claim_resolution_invalid`. Todos responden `422`.

## M-03 · Reclamaciones con evidencia

### Abrir (comensal) — `POST /bookings/{folio}/claims`

Igual que antes en JSON (`{ type, description, evidencePaths? }`) o **multipart** con los mismos campos y la evidencia como partes
`evidence[]` (o `evidence[0]`, `evidence[1]`…). Hasta **5 archivos** (`RiskRules::$claimEvidenceMaxFiles`) de hasta **8 MiB**,
fotos (JPEG/PNG/WebP) o PDF **validados por su firma** (`UploadValidator`), guardados en el disco privado `claim-evidence`
(`storage/app/private/claim-evidence/<claimId>/diner-<id>.<ext>`). `201 { claimId }`. Errores: `upload_invalid` (cantidad, tipo,
tamaño o parte rota; `details.maxFiles` / `details.maxBytes`), `upload_failed` (disco), y los de siempre (`claim_window_closed`,
`forbidden`, `validation_failed`). Al abrirla se fija el plazo del aliado: `allyResponseDeadline = createdAt + 48 h`.

### Leer — `GET /claims?status=open|resolved&bookingId=<uuid>` y `GET /claims/{id}`

Comensal: las que abrió; aliado: las de sus reservas; administrador: todas (máx. 200, las más recientes primero). Editor → `403`.
A quien no es parte, `GET /claims/{id}` responde `404`. `ClaimDetail`:

```json
{
  "id": "uuid", "bookingId": "uuid", "folio": "CCMX-…", "type": "noncompliance|health|damage", "status": "open|resolved",
  "description": "…", "openedByName": "Valeria Moreno", "allyId": "uuid", "allyName": "Mariana Ortega",
  "createdAt": ISO, "allyResponseDeadline": ISO|null, "allyResponse": "…"|null, "allyRespondedAt": ISO|null,
  "evidence": [{ "id": "uuid", "party": "diner|ally", "fileName": "cena.jpg", "contentType": "image/jpeg", "sizeBytes": 123, "createdAt": ISO }],
  "resolution": "…"|null, "outcome": "partial_refund|full_refund|credit|no_change"|null,
  "refundAmount": 150000|null, "creditAmount": 50000|null, "allyCharge": 100000, "refundId": "uuid"|null,
  "resolvedAt": ISO|null, "resolvedByName": "…"|null,
  "paidTotal": 780000, "allyPayout": 639600, "refundable": 780000
}
```

`refundable` = monto del pago aprobado − reembolsos pedidos o ejecutados (el tope del reembolso).

### Evidencia — `GET /claims/evidence/{id}`

El archivo binario (aunque se pida JSON) con su `Content-Type` real, `Content-Disposition: inline; filename=…` y `nosniff`. Solo el
comensal de la reclamación, el aliado de la reserva y el administrador; al resto `404`. Cada apertura queda en el log. El front lo
reenvía con `DownloadProxy` (`/api/claims/evidence/{id}`), nunca con una URL pública.

### Responder (aliado) — `POST /claims/{id}/response`

JSON `{ response }` o multipart con `response` y `evidence[]` (mismas reglas de archivos). Una sola vez, con la reclamación abierta
y antes de `allyResponseDeadline`; si no, `claim_response_closed`. Solo el aliado de la reserva (`forbidden`). Texto de 10 a 2000
caracteres (`validation_failed`). `null`. Avisa al equipo (`RiskNotifier::claimAnswered`). Responder no cierra la reclamación: el
pago sigue en pausa hasta que el administrador la resuelve.

### Resolver (administrador) — `POST /admin/claims/{id}/resolve`

`{ resolution, outcome?, amount?, allyCharge? }` (centavos). Sin `outcome` = `no_change` (compatible con el contrato anterior).

| `outcome`        | `amount`                          | `allyCharge`                         | Efecto                                                                         |
| ---------------- | --------------------------------- | ------------------------------------ | ------------------------------------------------------------------------------ |
| `partial_refund` | obligatorio, 0 < x ≤ `refundable` | 0 ≤ x ≤ min(reembolso, `allyPayout`) | Reembolso **pendiente** (`refunds.reason = claim:<id>`) con el cargo al aliado |
| `full_refund`    | se ignora (= `refundable`)        | igual                                | Igual, por todo lo reembolsable                                                |
| `credit`         | obligatorio, 0 < x ≤ total        | debe ser 0                           | Queda registrado en la reclamación (`credit_cents`); no mueve dinero           |
| `no_change`      | vacío o 0                         | debe ser 0                           | Solo cierra                                                                    |

El reembolso se ejecuta como cualquier otro desde «Dinero» (`POST /admin/refunds/{id}/execute`). El **descuento al aliado** viaja en
`refunds.ally_charge_cents` y `RegisterPayout` lo descuenta de sus pagos futuros (mecanismo de cargos pendientes que ya existía; se
descuenta si cabe completo en la liquidación). Errores: `claim_resolution_invalid` (con `details.maxCents` cuando aplica),
`invalid_transition` (ya resuelta), `forbidden`, `validation_failed`. La reserva y la reclamación se bloquean en ese orden.

## M-04 · Contracargos y disputas

### Aviso — `POST /webhooks/mercadopago` (el mismo endpoint de pagos)

Si la notificación es del tema de contracargos (`type`/`topic` = `chargebacks` o `topic_chargebacks_wh`, en la URL o en el cuerpo),
la procesa `ProcessChargebackWebhook`: **firma** (`PaymentWebhookVerifier`) → **consulta** `GET /v1/chargebacks/{id}` a la pasarela
(`ChargebackGateway`) → **una sola vez** por evento (`webhook_events`, clave `chargeback:<id>:<estado>`) → crea o actualiza la
disputa. `200 { outcome: opened | updated | duplicate | unmatched | ignored }`; firma inválida `401`; pasarela caída `502` (reintenta).

- `opened`: disputa `open` sobre la reserva del pago; **retiene el pago al aliado** de esa reserva y avisa al equipo y al aliado.
- `unmatched`: el pago no es nuestro; la disputa se guarda igual (sin reserva) y se registra (`dispute.unmatched`): nunca se descarta.
- Plazo: `deadlineAt = openedAt + 10 días corridos` (`DISPUTE_RESPONSE_DAYS`) o el `date_documentation_deadline` de Mercado Pago si es menor.

### Administración

| Método y ruta                                        | Resultado                                                                                            |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `GET /admin/disputes?status=&due=&q=&page=&perPage=` | `{ items: DisputeRow[], total, page, perPage, summary: { active, overdue, dueSoon, activeAmount } }` |
| `GET /admin/disputes/{id}`                           | `DisputeRow`                                                                                         |
| `GET /admin/disputes/{id}/evidence`                  | **HTML imprimible** (`text/html`, `attachment; filename="evidencia-<folio>.html"`)                   |
| `POST /admin/disputes/{id}/status`                   | `{ status: submitted                                                                                 | won | lost, note }`→`null`(nota obligatoria al resolver;`invalid_transition`) |

`status` es una lista (`open,submitted`); `due` = `overdue` (en curso y vencidas) o `soon` (en curso, vencen en ≤ 72 h). Orden: en
curso primero, luego por `deadlineAt` ascendente. `q` busca en folio, aliado, comensal e ids de la pasarela. `DisputeRow`:

```json
{ "id", "bookingId"|null, "folio"|null, "allyId"|null, "allyName"|null, "dinerName"|null, "provider": "mercadopago",
  "providerDisputeId", "providerPaymentId"|null, "status": "open|submitted|won|lost", "providerStatus"|null, "amount": 780000,
  "reason"|null, "openedAt", "deadlineAt", "submittedAt"|null, "resolvedAt"|null, "resolution"|null, "resolvedByName"|null,
  "allyPaid": false }
```

El **paquete de evidencia** (HTML en español, se guarda como PDF desde el navegador; Mercado Pago admite hasta 10 archivos de 10 MB)
trae: datos de la disputa; **aceptación de los T&C (versión y hora)**, solicitud, aceptación del aliado y pago; el servicio (folio,
paquete, fechas, lugar, invitados, total); el **check-in del aliado** (`bookings.on_the_way_at`, `started_at`, `finished_at`) y las
**alergias confirmadas** (`allergens`, `allergy_severity`, `allergies_confirmed_at`) si esas columnas existen (las agrega otra área;
si no, «Sin registro»); y el historial: pagos, correos enviados con el folio, reclamaciones, reseña y bitácora.

Mientras la disputa esté `open` o `submitted`: `GET /admin/payouts/due` no lista la reserva, `POST /admin/payouts` responde
`payout_on_hold` con `details = { reason: 'dispute', folio }` y en las ganancias del aliado aparece como `in_review`.

### Desarrollo — `POST /dev/checkout/{folio}/chargeback` `{ amount?, reason? }`

Crea un contracargo simulado sobre el pago aprobado de la reserva y lo entrega firmado al mismo `ProcessChargebackWebhook`.
`{ outcome, chargebackId }`; `404` si la reserva no tiene un pago aprobado.

## M-06 · Antifraude de la CLABE

`PUT /ally/payout-account` `{ clabe }` (mismo contrato, responde `null`):

- CLABE en la lista de bloqueo → `clabe_blocked` (el intento queda en la bitácora `ally.payout_account_blocked`).
- **Primera** CLABE o la misma de antes → sin retención.
- **Cambio** → retención del siguiente pago **72 h** (`CLABE_CHANGE_HOLD_HOURS`) y correo al aliado («si no fuiste tú, escríbenos»).
- Más de **2 cambios en 30 días** (contando este; `CLABE_VELOCITY_MAX_CHANGES`) → pagos **bloqueados hasta revisión**.

Ninguna CLABE nueva se guarda en claro: `clabe_changes` y `clabe_blocklist` guardan la huella HMAC-SHA256 (clave derivada de
`APP_KEY`), la clave del banco y los 4 últimos dígitos.

| Método y ruta                                     | Auth | Resultado                                                                            |
| ------------------------------------------------- | ---- | ------------------------------------------------------------------------------------ |
| `GET /ally/payout-status` (`?allyId=` solo admin) | A, M | `PayoutRiskView`                                                                     |
| `GET /admin/payout-holds`                         | M    | `PayoutRiskView[]` de los aliados retenidos o bloqueados                             |
| `POST /admin/payout-holds/{holdId}/release`       | M    | `{ note }` → `null` (`invalid_transition` si ya se liberó)                           |
| `GET /admin/clabe-blocklist`                      | M    | `[{ id, bankCode, last4, reason, createdAt, createdByName }]`                        |
| `POST /admin/clabe-blocklist`                     | M    | `{ clabe, reason }` → `201 { id }` (`invalid_clabe`, `validation_failed` si ya está) |
| `DELETE /admin/clabe-blocklist/{id}`              | M    | `null`                                                                               |

`PayoutRiskView = { allyId, allyName, status: clear|held|blocked, reason: clabe_change|velocity|blocklist|null, heldUntil: ISO|null,
holdId: uuid|null, clabeLast4, changesInWindow, lastChangeAt: ISO|null }`. La lista de bloqueo también bloquea al aliado cuya CLABE
**vigente** esté en ella (`reason = blocklist`, sin `holdId`: se resuelve quitándola de la lista o con otra CLABE).

`POST /admin/payouts` de un aliado retenido o bloqueado: `payout_on_hold` (`details = { reason: 'clabe_change', until }`) o
`payout_blocked` (`details = { reason: 'velocity' | 'blocklist' }`).

## M-07 · Bandeja de salida transaccional

En la **capa de transporte**: los notificadores siguen llamando a `Mailer::send` (sin cambios de interfaz). `LaravelMailer` guarda
cada correo en `email_deliveries` y despacha `DeliverEmail`, que lo entrega por `MAIL_MAILER` (`smtp`, o `outbox` en desarrollo:
`/dev/outbox` sigue funcionando). Estados `pending → sent | failed`; reintentos con espera exponencial (`60 s × 2^(intento−1)`, tope
1 h) hasta 5 intentos; candado por fila (`locked_until`) para no mandar dos veces. `php artisan mail:retry-due` (cada minuto en el
planificador) recoge lo que se haya quedado. El **tipo** (`kind`) es el método del notificador que lo mandó (`booking.paymentConfirmed`,
`account.claimOpened`, `risk.disputeOpened`…, deducido de la pila: `EmailKind`); `other` si no se reconoce.

| Método y ruta                                       | Resultado                                                                                                      |
| --------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| `GET /admin/emails?status=&kind=&q=&page=&perPage=` | `{ items: EmailRow[], total, page, perPage, kinds: string[], counts: { pending, sent, failed } }`              |
| `GET /admin/emails/{id}`                            | `EmailRow` + `{ text, html }`                                                                                  |
| `POST /admin/emails/{id}/resend`                    | `null`; solo fallidos (`invalid_transition`); vuelve a `pending` con intentos en cero; bitácora `email.resend` |

`EmailRow = { id: int, kind, to, subject, status, attempts, lastError, nextAttemptAt, sentAt, createdAt }`. En el detalle, los
códigos de un solo uso de los enlaces (`code=` de verificación y de restablecer contraseña) salen ocultos (`code=•••`): quien
administra no puede usar el enlace de otra persona; el cuerpo guardado no cambia y «Reenviar» manda el enlace completo. `q` busca en destinatario y
asunto; los más recientes primero.

Desarrollo: `GET|PUT /dev/mail/outage` `{ down: boolean }` simula el servidor de correo caído (los envíos fallan con «Servidor de correo
simulado caído»), para ver un correo fallar, reintentarse y reenviarse.

## Supuestos (para `ASSUMPTIONS.md`)

1. **Plazo del aliado para responder una reclamación: 48 h corridas** desde que se abre (configurable). El comensal aporta su
   evidencia al abrirla, dentro de la ventana de RF-12 (1 h incumplimiento, 24 h salud o daños).
2. **Evidencia**: hasta 5 archivos por envío, 8 MiB cada uno, fotos o PDF. Se conserva mientras exista la reclamación.
3. **El descuento al aliado acompaña a un reembolso** (no a un crédito) y no excede su pago de la reserva; sale de sus pagos futuros
   con el mecanismo de cargos pendientes (si no cabe completo en una liquidación, espera a la siguiente).
4. **Crédito** = se registra el monto en la reclamación; su aplicación a una reserva futura es manual (no hay monedero).
5. **Contracargos: 10 días corridos** por omisión, o el plazo de Mercado Pago si es menor. Un contracargo **perdido** no descuenta
   automáticamente al aliado (lo decide el equipo). Si el aliado ya cobró esa reserva, la retención ya no la alcanza
   (`allyPaid = true` lo indica).
6. **Tema y forma del aviso de contracargo de Mercado Pago** (`topic_chargebacks_wh` / `chargebacks`, `data.id`) y campos de
   `GET /v1/chargebacks/{id}` (`payments`, `amount`, `documentation_status`, `date_documentation_deadline`, `date_created`):
   validar con la documentación vigente y credenciales de prueba antes de producción (aquí se probó con dobles).
7. **CLABE**: la primera captura no retiene; un cambio retiene **72 h**; **más de 2 cambios en 30 días** bloquean hasta revisión.
   Las CLABEs anteriores al cambio no tienen huella (se calcula al consultarlas).
8. **Correos**: 5 intentos con espera exponencial de 1 min a 1 h; los enviados se conservan (sin poda automática todavía).

## Fuera de alcance (y por qué)

- **Plantillas de correo editables (es/en) y difusiones segmentadas** (M-07 «Alto valor»): la bandeja guarda y reenvía, pero el
  contenido sigue en código (`EmailTemplate` y los notificadores).
- **Envío automático de la evidencia a Mercado Pago**: el paquete se descarga y se sube a mano en el panel de la pasarela.
- **Mensajes entre las partes** dentro del paquete de evidencia: no existe mensajería en la plataforma; se incluyen los correos
  enviados.
- **Monedero de créditos** y aplicación automática del crédito en una reserva.
