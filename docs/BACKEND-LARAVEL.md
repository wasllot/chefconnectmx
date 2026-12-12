# Back-end en Laravel + MySQL

El servidor de producción es un **Plesk** (PHP + MySQL/MariaDB), así que el back-end vive en `backend/` como una API de
**Laravel 12** sobre **MySQL 8 / MariaDB 10.4+**. El front (Next.js, en la raíz del repositorio) deja de tocar la base de datos:
solo habla con esta API por HTTP. Este documento fija las reglas del código PHP; el contrato HTTP está en [API.md](API.md) y el
despliegue en [DEPLOY-PLESK.md](DEPLOY-PLESK.md).

La lógica de negocio se **portó** sin cambiar reglas desde el back-end TypeScript que tuvo el front (RF-01…RF-21), con las mismas
pruebas. Ese back-end se retiró en diciembre de 2026: **esta API es hoy la única implementación de las reglas** y su comportamiento
lo dictan su código y sus pruebas. La copia final del TS (para consultar cómo era algo) está en
`.archive/front-antes-del-retiro-back-ts-2026-12-08.zip`, local y fuera de git.

## Stack

PHP ≥ 8.2 (el servidor local tiene 8.2.12) · Laravel 12 · Sanctum (tokens) · MySQL 8.0+ / MariaDB 10.4+ (InnoDB, `utf8mb4`) ·
PHPUnit 11 · Larastan (PHPStan) · Laravel Pint. Sin Eloquent para el negocio: los repositorios usan el _query builder_
(`Illuminate\Database\ConnectionInterface`). El único modelo Eloquent es `App\Models\User`, que existe solo para que Sanctum
autentique.

## Capas y regla de dependencia

```
backend/app/
  Domain/          Reglas puras. Solo PHP estándar (DateTimeImmutable, intl no). Prohibido: Illuminate\*, App\Application,
                   App\Infrastructure, App\Http, App\Models.
  Application/     Casos de uso, puertos (interfaces) y modelos de lectura. Depende solo de Domain (+ Psr\Log, DateTime*).
                   Prohibido: Illuminate\*, App\Infrastructure, App\Http, App\Models.
  Infrastructure/  Adaptadores: MySQL, Mercado Pago, correo, archivos, Claude, hash/tokens. Aquí sí se usa Laravel.
  Http/            Controladores, peticiones validadas, middleware y presentadores JSON. Habla con Application por casos de uso
                   y lectores, jamás con repositorios ni con la base de datos.
  Providers/       Un proveedor de servicios por área: enlaza cada puerto con su adaptador.
```

`tests/Unit/ArchitectureTest.php` lee los `use` de cada archivo y **rompe la suite** si una capa importa lo que no debe (equivale
a la regla de ESLint del front anterior). Se corre con el resto de las pruebas.

### Mapa de nombres TS → PHP

Histórico: cómo se tradujo cada pieza del back-end TypeScript retirado (útil para leer la copia archivada).

| TypeScript                                  | PHP                                                                            |
| ------------------------------------------- | ------------------------------------------------------------------------------ |
| `src/domain/<área>/<archivo>.ts`            | `app/Domain/<Área>/<Clase>.php` (misma área; `shared` → `Shared`)              |
| `src/application/ports/*.ts`                | `app/Application/Ports/<Interfaz>.php` — **una interfaz por archivo**          |
| `src/application/read-models/*.ts`          | `app/Application/ReadModels/<Clase>.php` (DTO `final readonly`)                |
| `src/application/use-cases/*.ts`            | `app/Application/UseCases/<Área>/<CasoDeUso>.php`                              |
| `src/infrastructure/persistence/postgres-*` | `app/Infrastructure/Persistence/MySql<Nombre>.php`                             |
| `src/infrastructure/{payments,email,...}`   | `app/Infrastructure/{Payments,Mail,Storage,Translation,Auth,System}/`          |
| `tests/integration/*.test.ts`               | `tests/Integration/<Nombre>Test.php`                                           |
| pruebas `*.test.ts` de dominio y aplicación | `tests/Unit/Domain/...`, `tests/Unit/Application/...`                          |
| `src/app/api/**/route.ts` y Server Actions  | `app/Http/Controllers/Api/V1/<Área>/*Controller.php` + `routes/api/<área>.php` |

Los valores literales no cambian: códigos de error (`'lead_time_too_short'`), estados (`'requested'`), tipos (`'chef'`), nombres de
columna (`snake_case`).

## Convenciones del código PHP

- Todo archivo empieza con `declare(strict_types=1);`. Clases `final` salvo que haya motivo; objetos de valor, DTO y entidades
  inmutables son `final readonly class`. Un archivo = una clase/interfaz/enum (PSR-4).
- **Enums de PHP** (`enum X: string`) para todo conjunto cerrado (`AllyType`, `BookingStatus`, `UserRole`, `Locale`, `ErrorCode`…).
  Casos en PascalCase; el valor de respaldo es exactamente la cadena que usa el TS/SQL/JSON.
- **Dinero**: `App\Domain\Shared\Money` (centavos enteros, `int`). Prohibido `float` para dinero. El porcentaje redondea como el TS.
- **Fechas**: siempre `DateTimeImmutable` en UTC dentro del dominio, aplicación e infraestructura. La conversión a hora de México
  (`America/Mexico_City`) es una función del dominio (`Shared\MexicoTime`, equivalente de `shared/time.ts`). En la base van como
  `DATETIME(3)` UTC. Nadie llama a `new DateTimeImmutable()` ni `now()` suelto: se inyecta `App\Application\Ports\Clock`.
- **Fallos esperados** → `Result` (`App\Domain\Shared\Result`, subclases `Ok`/`Err`): `Result::ok($valor)`,
  `Result::fail(ErrorCode::X, 'mensaje', ['detalle' => …])`, `isOk()`, `isErr()`, `value()`, `error()`, `map()`, `unwrap()` (este
  último solo en pruebas). Solo se **lanza** ante bugs (`InvariantError`) o fallos técnicos (`ConcurrencyError`, `SlotTakenError`,
  `PaymentGatewayError`…). `DomainError` tiene `errorCode` (no `code`, que choca con `Exception::$code`), `details` y `getMessage()`.
- **Inyección por constructor** de puertos concretos que el caso de uso usa (`private readonly BookingRepository $bookings`). Sin
  fachadas, sin `app()`, sin `config()`, sin `env()` en Domain ni Application.
- **Casos de uso**: una clase por intención, método `execute(<Input> $input): Result` (o el tipo de retorno del TS). El _input_ es un
  `final readonly class <Nombre>Input` con las mismas propiedades que el TS (en camelCase), incluido `Actor $actor` cuando el TS lo
  tiene. La autorización sigue viviendo en el caso de uso, no en el controlador.
- **Transacciones**: los casos de uso que tocan dinero o estados usan `UnitOfWork::run(fn (Repositories $r) => …)` y bloquean la
  reserva (`lockById`/`lockByFolio`). Dentro de `run` solo se usan los repositorios que entrega `Repositories`.
- **Notificaciones** son de mejor esfuerzo: un correo caído nunca revierte un cambio de estado (`notifyBestEffort`).
- Comentarios y documentación en español; identificadores en inglés. Mensajes de `DomainError` en español (la UI traduce por código).
- Estilo: `vendor/bin/pint` (PSR-12 + reglas de Laravel). Análisis estático: `vendor/bin/phpstan analyse` (nivel 6, ver
  `phpstan.neon`). Tipa con `@param`/`@return` de forma genérica (`list<…>`, `array<string, …>`, `callable(…): T`).

### Composición y proveedores

No hay una "raíz de composición" gigante: cada área tiene su proveedor y Laravel autoconstruye los casos de uso por sus tipos.

| Proveedor (`app/Providers/`)     | Enlaza                                                                                                           |
| -------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `FoundationServiceProvider`      | `Clock`, `IdGenerator`, `UnitOfWork`, `Repositories`, `BusinessRules` (con los ajustes de `config/chefconnect`)  |
| `BookingServiceProvider`         | repositorios y lectores de reservas/pagos/reembolsos, pasarela, verificador de webhook, notificadores de reserva |
| `StudioServiceProvider`          | `AllyStudioRepository`, `FileStorage`, `TranslationService`                                                      |
| `BackOfficeServiceProvider`      | reseñas, reclamaciones, liquidaciones, gestión de aliados, `AdminReader`, `AccountNotifier`, `AuditLog`          |
| `CatalogIdentityServiceProvider` | `CatalogReader`, `UserDirectory`, servicios de cuentas                                                           |

Cada proveedor es de **una** área; no edites el de otra. Si necesitas un enlace nuevo, ponlo en el tuyo.

## Base de datos: de PostgreSQL a MySQL

El esquema vive en `backend/database/migrations/` (migraciones de Laravel; no se edita una ya aplicada en producción). Lo que
PostgreSQL hacía y MySQL no, y cómo se compensa:

| PostgreSQL (antes)                                | MySQL (ahora)                                                                                                                                                                                                                                                                             |
| ------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `EXCLUDE … gist` `bookings_ally_no_overlap`       | **Candado de la fila del aliado** (`SELECT … FROM ally_profiles WHERE id = ? FOR UPDATE`) + consulta de empalme, dentro de `BookingRepository::insert/update` siempre que el estado resultante aparte la fecha (`accepted`, `confirmed`, `completed`, `settled`). Lanza `SlotTakenError`. |
| `EXCLUDE … gist` `package_price_tiers_no_overlap` | Validación del dominio (`PriceTiers`) + candado del paquete al guardar (los escalones se reescriben completos).                                                                                                                                                                           |
| Índices parciales (`where status = …`)            | Índices compuestos `(status, columna)`.                                                                                                                                                                                                                                                   |
| `text[]`                                          | Columnas `JSON` (siempre se escribe un arreglo; MySQL no permite `DEFAULT` en JSON/TEXT).                                                                                                                                                                                                 |
| `jsonb`                                           | `JSON`.                                                                                                                                                                                                                                                                                   |
| Columnas `TEXT NOT NULL DEFAULT ''`               | `TEXT NOT NULL` **sin** default: los repositorios siempre escriben el valor (`''` si no hay).                                                                                                                                                                                             |
| `timestamptz`                                     | `DATETIME(3)` en UTC.                                                                                                                                                                                                                                                                     |
| `uuid` + `gen_random_uuid()`                      | `CHAR(36)`; los identificadores los genera la aplicación (`IdGenerator`).                                                                                                                                                                                                                 |
| Triggers `set_updated_at`                         | Lo escribe el repositorio (`updated_at = $clock->now()`).                                                                                                                                                                                                                                 |
| `lower(email)` único                              | `email` único con colación `utf8mb4_unicode_ci` (no distingue mayúsculas).                                                                                                                                                                                                                |
| CHECK con regex (`slug ~ …`)                      | Se valida en el dominio (`Slug`); los CHECK simples (rangos, listas de valores) sí se conservan.                                                                                                                                                                                          |
| Row Level Security + Supabase Auth/Storage        | No se porta: Laravel es la única puerta a la base. La autorización está en los casos de uso y en el middleware. Usuarios y contraseñas viven en `users`; archivos en discos de Laravel.                                                                                                   |
| `ON CONFLICT DO NOTHING`                          | `insertOrIgnore` y revisar filas afectadas (un `INSERT` fallido NO aborta la transacción en MySQL).                                                                                                                                                                                       |

Datos sensibles: **CURP, RFC y CLABE se guardan cifrados** con `Illuminate\Contracts\Encryption\Encrypter` (clave `APP_KEY`; hay que
respaldarla: sin ella esos campos no se pueden leer). Solo los adaptadores de persistencia cifran y descifran.

Deadlocks: `DB::transaction($work, attempts: 3)` reintenta ante deadlock. Orden de candados: **reserva → aliado** (el caso de uso
bloquea la reserva con `lockById`/`lockByFolio` y el repositorio toma el del aliado solo al apartar fecha). La revisión de empalme
es una lectura con candado compartido, para no decidir sobre una foto vieja de la transacción (REPEATABLE READ).

## Desarrollo local

```powershell
# API en http://127.0.0.1:8000, con OPcache (≈ 0.1 s por petición; `php artisan serve` no lo activa y tarda ≈ 1 s en Windows)
php -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.revalidate_freq=1 -S 127.0.0.1:8000 -t backend/public backend/server-dev.php
```

- Se lanza igual desde `.claude/launch.json` (`chefconnect-api`). El servidor de PHP atiende **una petición a la vez**: es solo
  para desarrollo (en Plesk, PHP-FPM).
- Base nueva: `php artisan migrate --seed` y, para datos de demostración, `php artisan db:seed --class=DemoDataSeeder` (incluye
  las fotos de `DemoMediaSeeder`). En una base que ya tiene aliados, las fotos se agregan con `php artisan db:seed --class=DemoMediaSeeder`.
- La cola (correos y avisos de revalidación al front) se procesa con `php artisan queue:work --stop-when-empty` (en Plesk lo
  lanza el planificador cada minuto).
- El front se conecta con `API_URL=http://127.0.0.1:8000` en `.env.local`, más `REVALIDATE_SECRET` e `INTERNAL_API_KEY` con los
  mismos valores que `backend/.env`.

## Pruebas

```powershell
cd backend
php artisan test                         # todo (Unit + Integration + Feature)
php artisan test --testsuite=Unit        # sin base de datos
composer check                           # pint --test + phpstan + phpunit
```

- Las pruebas de integración corren contra **MySQL/MariaDB real** (`RefreshDatabase`): los candados de fila y las restricciones
  importan. Solo se simula lo externo (pasarela, correo, Claude). Base por defecto: `chefconnect_test`.
- **Varias personas o agentes a la vez**: cada quien usa su propia base de pruebas con una variable de entorno
  (`chefconnect_test_domain`, `_booking`, `_studio`, `_office`, `_catalog` ya existen; el usuario `chefconnect` tiene permiso sobre
  todas las `chefconnect_test*`):
  `$env:DB_DATABASE='chefconnect_test_booking'; php artisan test --testsuite=Integration`
- Clase base `Tests\IntegrationTestCase` (usa `RefreshDatabase`, enlaza reloj fijo, ids secuenciales y dobles de pasarela, correo,
  traductor y almacenamiento). `Tests\Support\World::seed()` crea el escenario base
  (comensales, dos aliadas, paquete VIP con tres tiempos, escalones, disponibilidad diaria 10:00–24:00 en Sayulita).
- Una prueba de concurrencia real necesita dos conexiones y no puede ir envuelta en la transacción de `RefreshDatabase`: usa
  `DatabaseTruncation` y dos conexiones (ver `tests/Integration/Persistence/SlotConcurrencyTest.php` para el patrón).
- Dobles de lo externo listos para usar: `Tests\Support\Fakes\ExternalFakes::bind($this->app)` enlaza pasarela, verificador de
  webhook, notificadores, almacenamiento en memoria, traductor y correo.
- Toda regla del dominio y todo caso de uso lleva sus pruebas; las que tocan dinero son obligatorias.

## HTTP

Contrato completo en [API.md](API.md). Reglas generales:

- Prefijo `/api/v1`. Sin estado: autenticación con `Authorization: Bearer <token>` (Sanctum). El front guarda el token en una
  cookie httpOnly y lo reenvía desde el servidor; el navegador nunca habla con la API.
- Éxito `{ "data": … }`; error `{ "error": { "code", "message", "details" } }` con el código de `ErrorCode` y el estado HTTP de
  `App\Http\Support\ErrorStatus`.
- La identidad (`Actor`) sale **solo** del token; jamás del cuerpo de la petición.
- Cada controlador: valida la forma de la petición (`FormRequest`), construye el _input_ del caso de uso, lo ejecuta y presenta
  el resultado con `App\Http\Presenters\*` (los modelos de lectura no se serializan solos).
- Las rutas de cada área viven en su propio archivo `routes/api/<área>.php` (los incluye `routes/api.php`).

## Propiedad de archivos (para trabajar en paralelo sin pisarse)

| Área                       | Es dueña de                                                                                                                                                                                                                                                                                      |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Fundación                  | `config/`, `database/migrations/` base, `bootstrap/`, `routes/api.php`, `app/Application/Ports/{Clock,IdGenerator,UnitOfWork}`, `Repositories`, `Actor`, `UserRole`, `tests/{TestCase,IntegrationTestCase}.php`, `tests/Support/World.php`, `ArchitectureTest`, `Http/Support`, `Http/Responses` |
| Dominio                    | `app/Domain/**`, `tests/Unit/Domain/**`                                                                                                                                                                                                                                                          |
| Reservas y pagos           | puertos y casos de uso de reservas, pagos, reembolsos y trabajos programados; `Providers/BookingServiceProvider`; `routes/api/bookings.php`; correos de reserva                                                                                                                                  |
| Estudio del aliado         | `ally-studio`, archivos, traducción; `Providers/StudioServiceProvider`; `routes/api/studio.php`                                                                                                                                                                                                  |
| Administración y postventa | moderación, reseñas, reclamaciones, liquidaciones, lector de administración; `Providers/BackOfficeServiceProvider`; `routes/api/back-office.php`                                                                                                                                                 |
| Catálogo y cuentas         | lector del catálogo, contexto de reserva, identidad/sesión/tokens, datos de demostración; `Providers/CatalogIdentityServiceProvider`; `routes/api/{auth,catalog}.php`                                                                                                                            |

Si necesitas cambiar el esquema, **agrega** una migración nueva con tu propio prefijo de fecha (`2026_12_10_…`); no edites las de la
fundación. Si necesitas algo de otra área, léela, no la modifiques, y déjalo anotado en tu informe final.
