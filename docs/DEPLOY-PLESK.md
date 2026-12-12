# Despliegue en Plesk

Dos aplicaciones, dos sitios (subdominios) en el mismo Plesk:

| Sitio                   | Qué es                                   | Tecnología                | Raíz de documentos                  |
| ----------------------- | ---------------------------------------- | ------------------------- | ----------------------------------- |
| `api.chefconnectmx.com` | La API (`backend/`)                      | PHP ≥ 8.2 + MySQL/MariaDB | `…/api.chefconnectmx.com/public`    |
| `app.chefconnectmx.com` | El front (Next.js, raíz del repositorio) | Node.js ≥ 22.12           | la de la extensión Node.js de Plesk |

El WordPress actual (`chefconnectmx.com`) sigue siendo independiente (ver [BRAND-AND-SEO.md](BRAND-AND-SEO.md)). Los nombres de
subdominio son los del plan; cámbialos si decides otros.

> **Verificado en local, no en Plesk.** La API se probó contra MariaDB 10.4 con PHP 8.2; nada de esto se ha ejecutado todavía en el
> Plesk real. La lista de "Antes de abrir al público" al final es el recorrido que falta.

## 1. Requisitos del servidor

- **PHP 8.2 o superior** para el sitio de la API (Plesk → Sitio → _PHP Settings_). Extensiones: `mbstring`, `pdo_mysql`, `openssl`,
  `tokenizer`, `xml`, `ctype`, `fileinfo`, `bcmath`, `curl`, `zip`. Memoria ≥ 256 MB; `upload_max_filesize` ≥ 8 MB,
  `post_max_size` ≥ 45 MB y `max_file_uploads` ≥ 5 (la solicitud de un aliado lleva cinco documentos de hasta 8 MB cada uno).
- **MySQL 8.0+ o MariaDB 10.4+** (InnoDB, `utf8mb4`). Si es MariaDB, usa `DB_CONNECTION=mariadb` en el `.env`.
- **Composer** (la extensión de Plesk o la línea de comandos por SSH).
- **Zona horaria / tzdata**: la regla "hora local de México" usa la base de zonas horarias de PHP. México ya no tiene horario de
  verano; PHP ≥ 8.2.10 lo sabe. Si el servidor trae un PHP muy viejo, actualiza `timezonedb`.
- Para el front: **Node.js ≥ 22.12** (extensión _Node.js_ de Plesk). Si el servidor no lo ofrece, despliega el front en otro hosting
  (por ejemplo Vercel) apuntando `API_URL` a la API: no cambia nada de la API.

## 2. Base de datos

1. Plesk → _Databases_ → _Add Database_: nombre `chefconnect`, usuario propio con contraseña larga. No uses el usuario `root`.
2. Colación `utf8mb4_unicode_ci`.
3. Datos que van al `.env`: `DB_HOST` (normalmente `localhost`), `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.

La aplicación **no necesita** privilegios de `SUPER`, ni triggers, ni funciones almacenadas: el empalme de eventos de un aliado se
garantiza con candados de fila (ver [BACKEND-LARAVEL.md](BACKEND-LARAVEL.md)), de modo que funciona con un usuario de base de datos
de hosting compartido.

## 3. Subir y preparar la API

1. Sube `backend/` (Git de Plesk, o `git clone` por SSH). **Nunca subas** `.env` ni `vendor/`.
2. En el sitio, la **raíz de documentos debe ser `backend/public`** (Plesk → _Hosting & DNS_ → _Hosting Settings_). Así `.env`, `app/` y
   `storage/` quedan fuera de la web.
3. Por SSH (o con _Laravel Toolkit_ / el terminal de Plesk), dentro de `backend/`:

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env            # y edita los valores (sección 4)
php artisan key:generate        # SOLO la primera vez; guarda APP_KEY en un lugar seguro
php artisan migrate --force
php artisan db:seed --force     # datos de referencia (zonas y cocinas); es idempotente
php artisan storage:link        # expone las fotos públicas de los aliados en /storage
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan chefconnect:check   # debe terminar en "Configuración correcta."
```

Si el hosting no permite enlaces simbólicos, copia el contenido de `storage/app/public` a `public/storage` o configura un alias de
Apache/nginx de `/storage` a esa carpeta; lo único que importa es que `https://api…/storage/ally-media/<ruta>` sirva los archivos.

**Actualizar** (cada despliegue): `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`,
`php artisan config:cache route:cache event:cache`, `php artisan chefconnect:check`.

## 4. Variables de entorno de la API (`backend/.env`)

El detalle de cada una está comentado en `backend/.env.example`. Las obligatorias en producción:

| Variable                                | Valor                                                                                                                         |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `APP_ENV=production`, `APP_DEBUG=false` | Siempre. `APP_DEBUG=true` expone trazas y secretos                                                                            |
| `APP_KEY`                               | `php artisan key:generate`. **Cifra CURP, RFC y CLABE de los aliados: respáldala**                                            |
| `APP_URL`                               | `https://api.chefconnectmx.com` (sin barra final)                                                                             |
| `FRONTEND_URL`                          | `https://app.chefconnectmx.com` (va en los enlaces de los correos)                                                            |
| `DB_*`                                  | los de la sección 2                                                                                                           |
| `PAYMENTS_DRIVER=mercadopago`           | con `MERCADOPAGO_ACCESS_TOKEN` y `MERCADOPAGO_WEBHOOK_SECRET`                                                                 |
| `MAIL_MAILER=smtp`                      | con `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` (buzón de Plesk o servicio transaccional) |
| `QUEUE_CONNECTION=database`             | los correos se mandan desde el planificador (sección 5)                                                                       |
| `AUTH_REQUIRE_EMAIL_VERIFICATION=true`  | exige verificar el correo antes de iniciar sesión                                                                             |
| `SUPPORT_EMAIL`, `WHATSAPP_NUMBER`      | buzón del equipo y WhatsApp oficial                                                                                           |
| `TERMS_VERSION`, `PRIVACY_VERSION`      | versión vigente de los textos legales (cámbiala cuando cambie el texto)                                                       |
| `ANTHROPIC_API_KEY` (opcional)          | traducción asistida; sin clave el aliado escribe ambos idiomas                                                                |

`DEV_TOOLS` debe quedar en `false` (o ausente) y `PAYMENTS_DRIVER` **no** puede ser `simulated`: `chefconnect:check` lo marca como error.

## 5. Tareas programadas

Una sola tarea en Plesk → _Scheduled Tasks_ (o en _Laravel Toolkit_ → _Scheduler_), cada minuto:

```bash
cd /var/www/vhosts/chefconnectmx.com/api.chefconnectmx.com && /opt/plesk/php/8.2/bin/php artisan schedule:run >> /dev/null 2>&1
```

(la ruta de PHP y del sitio cambian según tu Plesk). El planificador (`routes/console.php`) se encarga de:

- cerrar las solicitudes sin respuesta y las aceptaciones sin pago, y liberar la fecha (cada 5 min);
- marcar como concluidos los servicios que ya terminaron (cada 5 min);
- mandar los recordatorios de 24 horas (cada 5 min);
- procesar la cola de correos (cada minuto, `queue:work --stop-when-empty`: en Plesk no hay procesos residentes);
- podar tokens vencidos (a diario).

Cada tarea es idempotente: correrlas dos veces seguidas no duplica nada. **Si esta tarea no existe, las solicitudes nunca vencen ni se
mandan correos**: es la comprobación más importante de la puesta en marcha.

## 6. HTTPS, Mercado Pago y correo

- Plesk → _SSL/TLS Certificates_ → Let's Encrypt para ambos subdominios y "Redirigir de HTTP a HTTPS". Laravel confía en el proxy
  de Plesk (`trustProxies`) para detectar `https` y la IP real.
- **Webhook de Mercado Pago** (Tus integraciones → Webhooks): `https://api.chefconnectmx.com/api/v1/webhooks/mercadopago`, evento
  _Pagos_, y copia el secreto a `MERCADOPAGO_WEBHOOK_SECRET`. Mercado Pago llama **directo a la API**, no al front. Empieza con las
  credenciales de PRUEBA.
- **Correo**: crea un buzón en Plesk (p. ej. `ayuda@chefconnectmx.com`) y usa su SMTP; configura SPF/DKIM/DMARC del dominio para que
  los avisos no caigan en spam.
- **Monitoreo**: `GET https://api.chefconnectmx.com/api/v1/health` responde `200` si la base de datos contesta. Los logs están en
  `backend/storage/logs/` (rotación diaria).

## 7. Desplegar el front (Next.js)

Plesk → el sitio `app.…` → _Node.js_: versión ≥ 22.12, "Application Mode: production", raíz de la aplicación = la raíz del
repositorio (donde está `package.json`), archivo de arranque = `node_modules/next/dist/bin/next` con argumentos `start`, o el script
`npm start`. Pasos: `npm ci`, `npm run build`, y reiniciar la aplicación desde Plesk.

Variables del front (`.env.production` o el panel de la extensión; ver `.env.example` de la raíz):

| Variable                     | Valor                                                                                                            |
| ---------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `API_URL`                    | `https://api.chefconnectmx.com` (sin `/api/v1` ni barra final). **Obligatoria**: sin ella el front no arranca    |
| `REVALIDATE_SECRET`          | el mismo valor que en `backend/.env`; firma los avisos de la API al publicar contenido (obligatoria)             |
| `INTERNAL_API_KEY`           | el mismo valor que en `backend/.env`; reporta los 404 y firma la IP del visitante que se reenvía (obligatoria)   |
| `APP_URL`                    | `https://app.chefconnectmx.com`                                                                                  |
| `NEXT_PUBLIC_MEDIA_BASE_URL` | solo si algún componente cliente necesita armar URL de fotos: `https://api.chefconnectmx.com/storage/ally-media` |
| analítica                    | `GA_MEASUREMENT_ID`, `META_PIXEL_ID`, `GOOGLE_ADS_ID`, `NEXT_PUBLIC_GOOGLE_ADS_PURCHASE_TARGET` (opcionales)     |

El navegador nunca habla con la API (el front la llama desde su servidor y guarda el token en una cookie httpOnly), así que no hace
falta CORS. Las fotos públicas sí se cargan directo desde `https://api…/storage/…`.

- **IP del visitante**: como todas las llamadas salen del servidor de Node, el front reenvía la IP real en `X-Client-Ip` (firmada
  con `INTERNAL_API_KEY`) para que los límites de uso de la API cuenten por visitante. La toma de `X-Real-IP` o del último salto
  de `X-Forwarded-For`: verifica que el nginx de Plesk delante de Node las envíe (`proxy_set_header X-Real-IP $remote_addr;`).
  Sin ellas, todos los visitantes comparten el límite de 20 intentos de inicio de sesión por minuto.
- **Fotos optimizadas**: `next/image` solo optimiza las fotos de `/storage/` del host de `API_URL` (al compilar). Si la API
  informa sus fotos con otro host (su `APP_URL`), se sirven en tamaño original: usa el mismo dominio en ambos.

## 8. Respaldos

- Base de datos: respaldo diario desde Plesk (_Backup Manager_) o `mysqldump`, con retención de al menos 14 días.
- `backend/storage/app/` (fotos y **documentos privados** de los aliados) y `backend/.env` (en especial `APP_KEY`).
- Prueba una restauración antes de abrir al público: un respaldo que nunca se restauró no es un respaldo.

## Antes de abrir al público

- [ ] `php artisan chefconnect:check` sin errores ni advertencias en el servidor.
- [ ] La tarea de `schedule:run` existe y se ejecuta (revisa `storage/logs` y crea una solicitud de prueba: debe vencer).
- [ ] Registro → correo de verificación → inicio de sesión funciona de punta a punta.
- [ ] Una reserva completa con credenciales de **prueba** de Mercado Pago: solicitud → aceptación → pago → webhook recibido → reserva confirmada.
- [ ] Un reembolso ejecutado desde el panel de administración contra la cuenta de prueba.
- [ ] Una foto de aliado subida y visible; un documento de solicitud descargable solo por el administrador.
- [ ] `APP_DEBUG=false`, `DEV_TOOLS=false`, `PAYMENTS_DRIVER=mercadopago` con credenciales de **producción** y webhook registrado.
- [ ] Respaldo de base de datos y de `storage/` restaurado en un entorno de prueba.
- [ ] Texto legal definitivo (términos y aviso de privacidad) cargado y `TERMS_VERSION`/`PRIVACY_VERSION` actualizadas.
