# API F5 · Oferta y confianza (P-01, P-02, P-03 y fotos)

Complemento de [API.md](API.md). Mismas reglas de serialización: dinero en **centavos enteros**, fechas ISO‑8601 UTC, ninguna
clave se omite (`null` explícito). Lo que aquí se agrega a un tipo **no cambia** las claves que ya existían.

## Inclusiones estructuradas del paquete (P-01)

Lista **cerrada** de conceptos (`App\Domain\Catalog\PackageInclusion`, `src/domain/catalog/package-inclusions.ts`), en el orden
en que se muestran:

| Clave               | Concepto                                      |
| ------------------- | --------------------------------------------- |
| `groceries`         | Compras e ingredientes                        |
| `onsite_service`    | Preparación y servicio en el lugar del evento |
| `kitchen_cleanup`   | Limpieza de la cocina                         |
| `cooking_equipment` | Equipo de cocina (o de barra)                 |
| `tableware`         | Vajilla y cristalería                         |
| `beverages`         | Bebidas                                       |
| `serving_staff`     | Meseros                                       |
| `gratuity`          | Propina                                       |
| `vat`               | IVA, si aplica                                |

- «No incluido» = el aliado no lo pone en ese paquete. La plataforma solo cobra el total del paquete; nunca suma extras.
- Se guarda en la fila del paquete (`packages.inclusions`, JSON `concepto → booleano`, y `inclusions_note_{es,en}`), así que
  **cada versión archivada conserva lo que se contrató**.
- Reparto estándar (paquete nuevo sin inclusiones, y backfill de la migración): compras, servicio, limpieza y equipo incluidos;
  vajilla, bebidas, meseros, propina e IVA aparte. Mixólogos y sommeliers: además vajilla/cristalería y bebidas incluidas.
- Al leer, un concepto desconocido se ignora y uno que falte cuenta como **no incluido**; una fila sin valor (`NULL`) se lee
  con el reparto estándar de su tipo.

### Salida (lectura)

`PackageView` (perfil público) y `StudioPackage` (`GET /ally/studio`) agregan, al final:

```jsonc
"inclusions": [
  { "item": "groceries", "included": true },
  // … los 9 conceptos, siempre todos y en orden
  { "item": "vat", "included": false }
],
"inclusionsNote": { "es": "Vajilla para 8", "en": "Tableware for 8" } // perfil: null si no hay nota; estudio: { "es": "", "en": "" }
```

### Entrada — `PUT /ally/packages`

`SavePackageInput` acepta dos campos **opcionales**:

| Campo            | Forma                                                          | Si no viene (o es `null`)                                                     |
| ---------------- | -------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| `inclusions`     | mapa `{ "groceries": true, … }` con claves de la lista cerrada | se conservan las del paquete que se edita; uno nuevo toma el reparto estándar |
| `inclusionsNote` | `{ es, en }` (máx. 300 caracteres por idioma)                  | se conserva la nota actual                                                    |

- Una clave fuera de la lista o un valor no booleano: `422 validation_failed` (`details.fields.inclusions`,
  `inclusions.<clave>`).
- La nota se recorta y se traduce como los demás textos del paquete (traducción asistida de mejor esfuerzo).

## Total estimado en la tarjeta del catálogo (P-01)

`GET /catalog/allies?guests=N`: cada `AllyListItem` agrega `guestEstimate`:

```jsonc
"guestEstimate": { "guests": 6, "from": 450000, "to": 1260000 } // null sin el filtro de invitados
```

- `from`/`to` = total (precio por persona del escalón que contiene a N × N) del paquete activo más barato y más caro que
  admite a N invitados. Lo calcula la API con los escalones publicados; es una referencia: el total definitivo se cotiza al
  enviar la solicitud.
- En el perfil (`GET /catalog/allies/{type}/{slug}`) siempre es `null`: ahí el selector de invitados calcula con los escalones
  (vista previa; manda el servidor).

## Qué se verificó (P-02)

`AllyProfileView` agrega, al final:

```jsonc
"verification": {
  "reviewedAt": "2026-12-07T19:16:42.863Z",  // aprobación de la solicitud (la primera); null si no hay
  "checks": ["identity", "address", "tax_ids", "experience", "payout_account"]
}
```

Cada punto aparece **solo si hay evidencia guardada** (`App\Domain\Ally\AllyVerification`), nunca el dato en sí:

| Punto            | Evidencia                                                                              |
| ---------------- | -------------------------------------------------------------------------------------- |
| `identity`       | documento `ine` entregado y no rechazado                                               |
| `address`        | documento `proof_of_address`                                                           |
| `tax_ids`        | CURP **y** RFC guardados (cifrados; solo se comprueba que existan) y `tax_certificate` |
| `experience`     | `experience_years ≥ rules.ally.minExperienceYears` y documento `cv`                    |
| `payout_account` | CLABE guardada (se valida su dígito verificador al capturarla)                         |

## Plazo de reembolso (P-03)

`GET /meta` → `rules` agrega:

```jsonc
"refundProcessingBusinessDays": { "min": 5, "max": 10 }
```

Regla **informativa** (no interviene en cálculos) de `BusinessRules`, ajustable con `BusinessRules::fromOverrides`
(`['refundProcessingBusinessDays' => ['min' => …, 'max' => …]]`). La usan la página `/guarantee` y el resumen de la garantía
en el detalle de una reserva que espera pago.

## Migración y datos de demostración

- `2026_12_12_300000_add_package_inclusions`: agrega `packages.inclusions` (JSON, anulable), `inclusions_note_es` e
  `inclusions_note_en` (TEXT, anulables) y completa los paquetes existentes con el reparto estándar de su tipo.
- `DemoOfferSeeder` (lo llama `DemoDataSeeder`; en una base existente: `php artisan db:seed --class=DemoOfferSeeder`): evidencia
  de verificación de los aliados de demostración (CURP/RFC ficticios cifrados y los cinco documentos de muestra en el disco
  privado), notas de «qué incluye» y un detalle de equipo acorde con el reparto estándar. Idempotente: solo llena lo vacío.
